<?php

namespace App\Services;

use App\Models\Headway;
use App\Models\Line;
use App\Models\Segment;
use App\Models\Station;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use SplPriorityQueue;

class RouteFinderService
{
    // shortcut: fixed walking assumptions at interchanges; upgrade with real paid-link walking times if the feed adds transfers.txt
    public const TRANSFER_BASE_SECONDS = 120;
    public const TRANSFER_MAX_METRES = 350;
    public const WALK_METRES_PER_SECOND = 1.0;
    public const UNKNOWN_HEADWAY_SECONDS = 900;

    // So large that one change less always wins, and time only breaks ties
    public const FEWEST_TRANSFERS_PENALTY_SECONDS = 3600;

    // The network only changes when gtfs:import runs, which rebuilds this cache entry
    public const CACHE_KEY = 'rail-network';

    protected Collection $stations;
    protected Collection $lines;
    protected array $edges;
    protected Collection $headways;
    protected CarbonInterface $at;

    /**
     * For each line that serves the start or the destination, find its fastest journey and the one with fewest transfers, fastest first.
     * Plus the plain fastest journey, which may simply be a walk to a station next door.
     */
    public function options(string $fromName, string $toName, CarbonInterface $at): array
    {
        $lines = fn ($name) => Station::query()->where('name', $name)->distinct()->pluck('line_id');
        // Each search is [arrival line, departure line, transfer penalty]
        $searches = collect([[null, null, 0]]);

        foreach ([0, static::FEWEST_TRANSFERS_PENALTY_SECONDS] as $penalty) {
            $lines($toName)->each(fn ($line) => $searches->push([$line, null, $penalty]));
            $lines($fromName)->each(fn ($line) => $searches->push([null, $line, $penalty]));
        }

        $options = $searches
            ->map(fn ($search) => $this->find($fromName, $toName, $at, $search[0], $search[2], $search[1]))
            ->filter()
            ->keyBy('signature');

        // A station within walking distance needs no train, and the train options there are detours
        if ($options->has('')) {
            $options = $options->only('');
        }

        $minTransfers = $options->min('transfers');
        // A badge every option shares tells nothing apart
        $tied = $options->pluck('transfers')->unique()->count() === 1;

        return $options
            ->map(fn ($option) => $option + ['fewest_transfers' => !$tied && $option['transfers'] === $minTransfers])
            ->sortBy('total_seconds')
            ->values()
            ->all();
    }

    /**
     * Find the fastest journey between two station names, or null if none.
     *
     * With $toLineId, the journey must arrive on that line's platform by riding it; with $fromLineId, leave from that line's platform by riding it.
     * With $transferPenalty, each change of train counts that much extra when choosing, but not in the times shown.
     */
    public function find(string $fromName, string $toName, CarbonInterface $at, string|null $toLineId = null, int $transferPenalty = 0, string|null $fromLineId = null): null|array
    {
        $this->loadNetwork();
        $this->headways = Headway::query()->where('service_id', static::serviceId($at))->get();
        $this->at = $at;

        $sources = $this->stations->where('name', $fromName)
            ->when($fromLineId, fn ($stations) => $stations->where('line_id', $fromLineId))
            ->keys();
        $targets = $this->stations->where('name', $toName)
            ->when($toLineId, fn ($stations) => $stations->where('line_id', $toLineId))
            ->keys()
            ->flip();
        $fromNamed = $this->stations->where('name', $fromName)->keys()->flip();
        $toNamed = $this->stations->where('name', $toName)->keys()->flip();

        if ($sources->isEmpty() || $targets->isEmpty() || $fromName === $toName) {
            return null;
        }

        $edges = $this->edges;
        // A state is a station plus the train we're on there ('' on the platform), so a through train isn't lost to a walk-in
        $dist = [];
        $time = [];
        $boardings = [];
        $prev = [];
        $done = [];
        $queue = new SplPriorityQueue();

        foreach ($sources as $id) {
            $dist["{$id}|"] = $time["{$id}|"] = $boardings["{$id}|"] = 0;
            $queue->insert("{$id}|", 0);
        }

        while (!$queue->isEmpty()) {
            $state = $queue->extract();

            if (isset($done[$state])) {
                continue;
            }

            $done[$state] = true;
            [$id, $arrivedOn] = explode('|', $state, 2);

            if ($targets->has($id)) {
                return $this->journey($state, $prev, $time[$state]);
            }

            // Reaching the destination on another line's platform means we've arrived, so don't go on from it
            if ($toNamed->has($id)) {
                continue;
            }

            foreach ($edges[$id] ?? [] as $edge) {
                // Coming back through the start is never worth showing
                if ($fromNamed->has($edge['to'])) {
                    continue;
                }

                if ($toLineId && !$edge['ride'] && $targets->has($edge['to'])) {
                    continue;
                }

                if ($fromLineId && !$edge['ride'] && $arrivedOn === '' && $sources->contains($id)) {
                    continue;
                }

                $wait = 0;
                $penalty = 0;
                $headway = null;
                $boarding = $edge['ride'] && $edge['ride'] !== $arrivedOn;

                if ($boarding) {
                    // How often the train runs when we reach its platform, not when the journey starts
                    $headway = $this->headway($edge['line_id'], $edge['direction_id'], $time[$state]);
                    $wait = intdiv($headway ?? static::UNKNOWN_HEADWAY_SECONDS, 2);
                    $penalty = $boardings[$state] > 0 ? $transferPenalty : 0;
                }

                $next = $edge['to'] . '|' . $edge['ride'];
                $cost = $dist[$state] + $wait + $penalty + $edge['seconds'];

                if ($cost < ($dist[$next] ?? PHP_INT_MAX)) {
                    $dist[$next] = $cost;
                    $time[$next] = $time[$state] + $wait + $edge['seconds'];
                    $boardings[$next] = $boardings[$state] + ($boarding ? 1 : 0);
                    $prev[$next] = ['state' => $state, 'from' => $id, 'edge' => $edge, 'wait' => $wait, 'headway' => $headway];
                    $queue->insert($next, -$cost);
                }
            }
        }

        return null;
    }

    /**
     * Get every station keyed by id, each with its line loaded.
     */
    public function stations(): Collection
    {
        $this->loadNetwork();

        return $this->stations;
    }

    /**
     * Get every line keyed by id.
     */
    public function lines(): Collection
    {
        $this->loadNetwork();

        return $this->lines;
    }

    /**
     * Rebuild the cached network from the database, after the timetables change.
     */
    public static function refreshCache(): void
    {
        Cache::forget(static::CACHE_KEY);
        (new static())->loadNetwork();
    }

    /**
     * Load the stations, lines and graph once per instance, from the cache when it has them.
     */
    protected function loadNetwork(): void
    {
        if (isset($this->edges)) {
            return;
        }

        // Plain arrays, since the cache is set not to store objects (cache.serializable_classes)
        $network = Cache::rememberForever(static::CACHE_KEY, function () {
            $stations = Station::all()->keyBy('id');

            return [
                'stations' => $stations->map->getAttributes()->values()->all(),
                'lines' => Line::all()->map->getAttributes()->all(),
                'edges' => static::edges($stations),
            ];
        });

        $this->lines = Line::hydrate($network['lines'])->keyBy('id');
        $this->stations = Station::hydrate($network['stations'])
            ->each(fn (Station $station) => $station->setRelation('line', $this->lines[$station->line_id]))
            ->keyBy('id');
        $this->edges = $network['edges'];
    }

    /**
     * Build the graph: rides along each line, and walks between interchange platforms.
     */
    protected static function edges(Collection $stations): array
    {
        $edges = [];

        foreach (Segment::all() as $segment) {
            $edges[$segment->from_station_id][] = [
                'to' => $segment->to_station_id,
                'seconds' => $segment->seconds,
                'ride' => $segment->line_id . '|' . $segment->direction_id,
                'line_id' => $segment->line_id,
                'direction_id' => (int) $segment->direction_id,
                'headsign' => $segment->headsign,
            ];
        }

        foreach ($stations as $a) {
            foreach ($stations as $b) {
                if ($a->line_id === $b->line_id) {
                    continue;
                }

                $metres = static::distance($a, $b);

                if ($a->name === $b->name || $metres <= static::TRANSFER_MAX_METRES) {
                    $edges[$a->id][] = [
                        'to' => $b->id,
                        'seconds' => static::TRANSFER_BASE_SECONDS + (int) round($metres / static::WALK_METRES_PER_SECOND),
                        'ride' => null,
                    ];
                }
            }
        }

        return $edges;
    }

    /**
     * Turn the shortest path into ride and walk legs.
     */
    protected function journey(string $target, array $prev, int $totalSeconds): array
    {
        $steps = [];

        for ($state = $target; isset($prev[$state]); $state = $prev[$state]['state']) {
            array_unshift($steps, $prev[$state]);
        }

        $legs = [];

        foreach ($steps as $step) {
            $edge = $step['edge'];
            $last = array_key_last($legs);

            if ($edge['ride'] && $last !== null && ($legs[$last]['ride'] ?? null) === $edge['ride']) {
                $legs[$last]['to'] = $this->stations[$edge['to']];
                $legs[$last]['stops']++;
                $legs[$last]['stations'][] = $this->stations[$edge['to']];
                $legs[$last]['seconds'] += $edge['seconds'];
            } elseif ($edge['ride']) {
                $legs[] = [
                    'type' => 'ride',
                    'ride' => $edge['ride'],
                    'line' => $this->lines[$edge['line_id']],
                    'headsign' => $edge['headsign'],
                    'headway_seconds' => $step['headway'],
                    'wait_seconds' => $step['wait'],
                    'from' => $this->stations[$step['from']],
                    'to' => $this->stations[$edge['to']],
                    'stops' => 1,
                    'stations' => [$this->stations[$step['from']], $this->stations[$edge['to']]],
                    'seconds' => $edge['seconds'],
                ];
            } else {
                $legs[] = [
                    'type' => 'walk',
                    'from' => $this->stations[$step['from']],
                    'to' => $this->stations[$edge['to']],
                    'seconds' => $edge['seconds'],
                ];
            }
        }

        $rides = array_filter($legs, fn ($leg) => $leg['type'] === 'ride');

        return [
            'legs' => $legs,
            'signature' => implode(' ', array_map(fn ($leg) => "{$leg['ride']}:{$leg['from']->id}-{$leg['to']->id}", $rides)),
            'transfers' => max(0, count($rides) - 1),
            'total_seconds' => $totalSeconds,
            'arrive_at' => $this->at->copy()->addSeconds($totalSeconds),
        ];
    }

    /**
     * Get the headway of a line and direction $elapsed seconds into the journey, or null outside operating hours.
     */
    protected function headway(string $lineId, int $directionId, int $elapsed): null|int
    {
        // Past midnight this passes the last service of the day, so it finds none
        $seconds = $this->at->secondsSinceMidnight() + $elapsed;

        return $this->headways->first(
            fn ($headway) => $headway->line_id === $lineId &&
            (int) $headway->direction_id === $directionId &&
            $headway->start_seconds <= $seconds &&
            $seconds < $headway->end_seconds
        )?->headway_seconds;
    }

    /**
     * Get the GTFS service id that runs on the given day.
     */
    public static function serviceId(CarbonInterface $at): string
    {
        return match (true) {
            $at->isSaturday() => 'Sat',
            $at->isSunday() => 'Sun',
            default => 'MonFri',
        };
    }

    /**
     * Get the distance in metres between two stations (haversine).
     */
    public static function distance(Station $a, Station $b): float
    {
        $dLat = deg2rad($b->lat - $a->lat);
        $dLon = deg2rad($b->lon - $a->lon);
        $h = sin($dLat / 2) ** 2 + cos(deg2rad($a->lat)) * cos(deg2rad($b->lat)) * sin($dLon / 2) ** 2;

        return 6371000 * 2 * asin(sqrt($h));
    }
}
