<?php

namespace App\Console\Commands;

use App\Models\Headway;
use App\Models\Line;
use App\Models\Segment;
use App\Models\Station;
use App\Services\RouteFinderService;
use Database\Seeders\ErlSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

#[Signature('gtfs:import')]
#[Description('Import the Rapid Rail KL and KTM Komuter GTFS static feeds from data.gov.my')]
class GtfsImportCommand extends Command
{
    // Words title case would get wrong, keyed by their upper case form
    public const NAME_WORDS = [
        'BK5' => 'BK5', 'CBP' => 'CBP', 'IOI' => 'IOI', 'KL' => 'KL', 'KLCC' => 'KLCC', 'KLIA' => 'KLIA',
        'PWTC' => 'PWTC', 'SA' => 'SA', 'SS' => 'SS', 'UITM' => 'UiTM', 'UOB' => 'UOB', 'UPM' => 'UPM',
        'USJ' => 'USJ', 'USJ7' => 'USJ7', 'REDONE' => 'redONE', 'UKM' => 'UKM',
        // KTMB abbreviations and spellings, so its stations match Rapid Rail ones
        'BDR' => 'Bandar', 'JLN' => 'Jalan', 'KG' => 'Kampung', 'PEL' => 'Pelabuhan', 'SEL' => 'Selatan',
        'TASEK' => 'Tasik', 'KENTOMENN' => 'Kentonmen', 'MIDVALLEY' => 'Mid Valley',
    ];

    // Whole names to replace, keyed by the feed's name
    public const NAME_ALIASES = [
        'PERHENTIAN MIDVALLEY' => 'Mid Valley',
    ];
    public const PRASARANA_URL = 'https://api.data.gov.my/gtfs-static/prasarana?category=rapid-rail-kl';
    public const KTMB_URL = 'https://api.data.gov.my/gtfs-static/ktmb';

    // Line colours as Moovit shows them (sampled from its KL line badges), by line code; the feeds' own differ, e.g. Shah Alam is magenta there.
    // Sunway BRT isn't listed: Moovit shows a plain bus badge for it, so it keeps the feed's colour
    public const LINE_COLORS = [
        'AGL' => 'EB7203',
        'SPL' => '7A212E',
        'KJL' => 'E30046',
        'SAL' => '00AAE4',
        'MRL' => '80BD01',
        'KGL' => '008000',
        'PYL' => 'FFCC00',
        'SRL' => '3C5A9F',
        'PKL' => 'DC2420',
    ];

    // Klang Valley Komuter only; the feed also has ETS, Intercity and the northern and southern shuttles
    public const KTM_LINES = [
        'KC05_KB18' => 'SRL',
        'KA15_KD19' => 'PKL',
    ];

    // Trains per hour are counted where every Komuter train passes, not at a terminus they reach an hour later
    public const KTM_COUNT_AT_STOP = '19100';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $prasarana = $this->download(static::PRASARANA_URL, ['routes', 'stops', 'trips', 'stop_times', 'frequencies']);
        $ktmb = $this->download(static::KTMB_URL, ['routes', 'stops', 'trips', 'stop_times', 'calendar']);

        DB::transaction(function () use ($prasarana, $ktmb) {
            Headway::query()->delete();
            Segment::query()->delete();
            Station::query()->delete();
            Line::query()->delete();

            $this->storePrasarana($prasarana);
            $this->storeKtmb($ktmb);

            // No feed has the ERL, so put the hand-entered lines back after replacing the network
            (new ErlSeeder())->run();

            foreach (static::LINE_COLORS as $code => $color) {
                Line::query()->where('code', $code)->update(['color' => $color, 'text_color' => 'FFFFFF']);
            }
        });

        $this->components->info(sprintf(
            'Imported %d lines, %d stations, %d segments and %d headways.',
            Line::count(),
            Station::count(),
            Segment::count(),
            Headway::count()
        ));

        RouteFinderService::refreshCache();

        return self::SUCCESS;
    }

    /**
     * Download a GTFS zip and read the given files from it.
     */
    protected function download(string $url, array $files): array
    {
        $path = tempnam(sys_get_temp_dir(), 'gtfs');

        try {
            Http::timeout(60)->sink($path)->get($url)->throw();

            return $this->readZip($path, $files);
        } finally {
            @unlink($path);
        }
    }

    /**
     * Read the given GTFS files from the zip.
     */
    protected function readZip(string $path, array $files): array
    {
        $zip = new ZipArchive();

        if ($zip->open($path) !== true) {
            throw new RuntimeException('The downloaded GTFS feed is not a valid zip file.');
        }

        $feed = [];

        foreach ($files as $name) {
            $contents = $zip->getFromName("{$name}.txt");

            if ($contents === false) {
                throw new RuntimeException("The GTFS feed has no {$name}.txt.");
            }

            $feed[$name] = static::parseCsv($contents);
        }

        $zip->close();

        return $feed;
    }

    /**
     * Store the Rapid Rail feed, which gives one stop pattern per line and headways in frequencies.txt.
     */
    protected function storePrasarana(array $feed): void
    {
        foreach ($feed['routes'] as $route) {
            Line::create([
                'id' => $route['route_id'],
                'code' => $route['route_short_name'],
                'name' => $route['route_long_name'],
                'category' => $route['category'],
                'color' => $route['route_color'],
                'text_color' => $route['route_text_color'],
            ]);
        }

        // Trusting trips.txt for the line: route_id in stop_times.txt uses other codes (AGL vs AG)
        $trips = collect($feed['trips'])->keyBy('trip_id');
        $stopTimes = collect($feed['stop_times'])
            ->filter(fn ($row) => $trips->has($row['trip_id']))
            ->groupBy('trip_id')
            ->map(fn ($rows) => $rows->sortBy(fn ($row) => (int) $row['stop_sequence'])->values());

        $stationLines = [];

        foreach ($stopTimes as $tripId => $rows) {
            foreach ($rows as $row) {
                $stationLines[$row['stop_id']] = $trips[$tripId]['route_id'];
            }
        }

        foreach ($feed['stops'] as $stop) {
            if (isset($stationLines[$stop['stop_id']])) {
                Station::create([
                    'id' => $stop['stop_id'],
                    'line_id' => $stationLines[$stop['stop_id']],
                    'name' => static::stationName($stop['stop_name']),
                    'lat' => $stop['stop_lat'],
                    'lon' => $stop['stop_lon'],
                ]);
            }
        }

        // Every service day runs the same stop pattern, so one trip per line and direction gives the segments
        $patternTrips = $trips
            ->filter(fn ($trip) => $stopTimes->has($trip['trip_id']))
            ->sortBy(fn ($trip) => $trip['service_id'] === 'MonFri' ? 0 : 1)
            ->unique(fn ($trip) => $trip['route_id'] . '|' . $trip['direction_id']);

        foreach ($patternTrips as $trip) {
            $rows = $stopTimes[$trip['trip_id']];

            for ($i = 1; $i < $rows->count(); $i++) {
                Segment::create([
                    'line_id' => $trip['route_id'],
                    'direction_id' => (int) $trip['direction_id'],
                    'headsign' => $trip['trip_headsign'],
                    'from_station_id' => $rows[$i - 1]['stop_id'],
                    'to_station_id' => $rows[$i]['stop_id'],
                    'seconds' => static::toSeconds($rows[$i]['arrival_time']) - static::toSeconds($rows[$i - 1]['arrival_time']),
                ]);
            }
        }

        foreach ($feed['frequencies'] as $frequency) {
            $trip = $trips[$frequency['trip_id']] ?? null;

            if ($trip) {
                Headway::create([
                    'line_id' => $trip['route_id'],
                    'direction_id' => (int) $trip['direction_id'],
                    'service_id' => $trip['service_id'],
                    'start_seconds' => static::toSeconds($frequency['start_time']),
                    'end_seconds' => static::toSeconds($frequency['end_time']),
                    'headway_seconds' => (int) $frequency['headway_secs'],
                ]);
            }
        }
    }

    /**
     * Store the KTMB Komuter lines, which have a timetable instead of frequencies.
     *
     * Trains short-turn, so segments come from every trip, and headways from trains per hour at KL Sentral.
     */
    protected function storeKtmb(array $feed): void
    {
        $routes = collect($feed['routes'])->keyBy('route_id')->only(array_keys(static::KTM_LINES));
        $trips = collect($feed['trips'])->keyBy('trip_id')->filter(fn ($trip) => $routes->has($trip['route_id']));
        $stops = collect($feed['stops'])->keyBy('stop_id');
        $stopTimes = collect($feed['stop_times'])
            ->filter(fn ($row) => $trips->has($row['trip_id']))
            ->groupBy('trip_id')
            ->map(fn ($rows) => $rows->sortBy(fn ($row) => (int) $row['stop_sequence'])->values());
        $serviceDays = collect($feed['calendar'])->keyBy('service_id')->map(fn ($calendar) => array_keys(array_filter([
            'MonFri' => $calendar['monday'],
            'Sat' => $calendar['saturday'],
            'Sun' => $calendar['sunday'],
        ])));

        foreach ($routes as $routeId => $route) {
            $code = static::KTM_LINES[$routeId];
            // Both lines share stop ids (e.g. KL Sentral), but a station here belongs to one line
            $stationId = fn ($stopId) => "{$stopId}-{$code}";

            Line::create([
                'id' => $routeId,
                'code' => $code,
                'name' => $route['route_short_name'],
                'category' => 'KTM',
                'color' => $route['route_color'],
                'text_color' => $route['route_text_color'],
            ]);

            $routeTrips = $stopTimes->filter(fn ($rows, $tripId) => $trips[$tripId]['route_id'] === $routeId);

            foreach ($routeTrips->flatten(1)->pluck('stop_id')->unique() as $stopId) {
                Station::create([
                    'id' => $stationId($stopId),
                    'line_id' => $routeId,
                    'name' => static::stationName($stops[$stopId]['stop_name']),
                    'lat' => $stops[$stopId]['stop_lat'],
                    'lon' => $stops[$stopId]['stop_lon'],
                ]);
            }

            foreach ($routeTrips->groupBy(fn ($rows, $tripId) => $trips[$tripId]['direction_id'], preserveKeys: true) as $directionId => $directionTrips) {
                $terminus = $directionTrips->sortByDesc(fn ($rows) => $rows->count())->first()->last()['stop_id'];
                $headsign = 'To ' . static::stationName($stops[$terminus]['stop_name']);
                $durations = [];

                foreach ($directionTrips as $rows) {
                    for ($i = 1; $i < $rows->count(); $i++) {
                        $durations[$rows[$i - 1]['stop_id']][$rows[$i]['stop_id']][] = static::toSeconds($rows[$i]['arrival_time']) - static::toSeconds($rows[$i - 1]['arrival_time']);
                    }
                }

                foreach ($durations as $from => $tos) {
                    foreach ($tos as $to => $seconds) {
                        Segment::create([
                            'line_id' => $routeId,
                            'direction_id' => (int) $directionId,
                            'headsign' => $headsign,
                            'from_station_id' => $stationId($from),
                            'to_station_id' => $stationId($to),
                            'seconds' => (int) collect($seconds)->median(),
                        ]);
                    }
                }

                foreach ($directionTrips->groupBy(fn ($rows, $tripId) => $trips[$tripId]['service_id']) as $serviceId => $serviceTrips) {
                    $trainsPerHour = $serviceTrips
                        ->map(fn ($rows) => $rows->firstWhere('stop_id', static::KTM_COUNT_AT_STOP))
                        ->filter()
                        ->countBy(fn ($row) => intdiv(static::toSeconds($row['departure_time']), 3600));

                    foreach ($serviceDays[$serviceId] ?? [] as $day) {
                        foreach ($trainsPerHour as $hour => $trains) {
                            Headway::create([
                                'line_id' => $routeId,
                                'direction_id' => (int) $directionId,
                                'service_id' => $day,
                                'start_seconds' => $hour * 3600,
                                'end_seconds' => ($hour + 1) * 3600,
                                'headway_seconds' => intdiv(3600, $trains),
                            ]);
                        }
                    }
                }
            }
        }
    }

    /**
     * Parse a GTFS CSV file into rows keyed by header.
     */
    public static function parseCsv(string $contents): array
    {
        $lines = preg_split('/\r\n|\n|\r/', preg_replace('/^\xEF\xBB\xBF/', '', $contents));
        $header = array_map('trim', str_getcsv(array_shift($lines), escape: ''));
        $rows = [];

        foreach ($lines as $line) {
            if (trim($line) !== '') {
                $rows[] = array_combine($header, array_pad(str_getcsv($line, escape: ''), count($header), ''));
            }
        }

        return $rows;
    }

    /**
     * Convert a GTFS time (H:MM:SS, may pass 24:00) to seconds after midnight.
     */
    public static function toSeconds(string $time): int
    {
        [$h, $m, $s] = array_map('intval', explode(':', trim($time)));

        return $h * 3600 + $m * 60 + $s;
    }

    /**
     * Turn an upper case GTFS stop name into normal case, e.g. "KL SENTRAL - REDONE" to "KL Sentral - redONE".
     */
    public static function stationName(string $name): string
    {
        $name = trim($name);

        if (isset(static::NAME_ALIASES[$name])) {
            return static::NAME_ALIASES[$name];
        }

        // Already mixed case, e.g. "SunU-Monash"
        if ($name !== Str::upper($name)) {
            return $name;
        }

        return preg_replace_callback('/[A-Z0-9]+/i', fn ($word) => static::NAME_WORDS[Str::upper($word[0])] ?? $word[0], Str::title($name));
    }
}
