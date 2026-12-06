<?php

namespace Database\Seeders;

use App\Models\Headway;
use App\Models\Line;
use App\Models\Segment;
use App\Models\Station;
use Illuminate\Database\Seeder;

/**
 * Express Rail Link (KLIA Ekspres and KLIA Transit), entered by hand since data.gov.my has no ERL feed.
 *
 * shortcut: times and frequencies typed from kliaekspres.com (Dec 2026), check them there when ERL changes its timetable.
 */
class ErlSeeder extends Seeder
{
    public const LINES = [
        'KE' => ['code' => 'KE', 'name' => 'KLIA Ekspres', 'color' => '87319A'],
        'KT' => ['code' => 'KT', 'name' => 'KLIA Transit', 'color' => '00A19C'],
    ];

    // Coordinates are approximate; they only decide which platforms count as an interchange
    public const STATIONS = [
        'KE' => [
            ['KE1', 'KL Sentral', 3.134400, 101.686600],
            ['KE2', 'KLIA T1', 2.756400, 101.704900],
            ['KE3', 'KLIA T2', 2.745300, 101.683200],
        ],
        'KT' => [
            ['KT1', 'KL Sentral', 3.134400, 101.686600],
            ['KT2', 'Bandar Tasik Selatan', 3.076100, 101.711100],
            ['KT3', 'Putrajaya & Cyberjaya', 2.931800, 101.671000],
            ['KT4', 'Salak Tinggi', 2.823600, 101.726200],
            ['KT5', 'KLIA T1', 2.756400, 101.704900],
            ['KT6', 'KLIA T2', 2.745300, 101.683200],
        ],
    ];

    // Minutes from the previous station, from KL Sentral outwards
    public const MINUTES = [
        'KE' => [28, 3],
        'KT' => [7, 12, 9, 7, 4],
    ];

    // Every 15 minutes in weekday peaks, 30 otherwise, 5 AM to midnight
    public const HEADWAYS = [
        'MonFri' => [[5, 6, 30], [6, 9, 15], [9, 16, 30], [16, 19, 15], [19, 24, 30]],
        'Sat' => [[5, 24, 30]],
        'Sun' => [[5, 24, 30]],
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $lineIds = array_keys(static::LINES);

        Headway::query()->whereIn('line_id', $lineIds)->delete();
        Segment::query()->whereIn('line_id', $lineIds)->delete();
        Station::query()->whereIn('line_id', $lineIds)->delete();
        Line::query()->whereIn('id', $lineIds)->delete();

        foreach (static::LINES as $lineId => $line) {
            Line::create($line + ['id' => $lineId, 'category' => 'ERL', 'text_color' => 'FFFFFF']);

            $stations = static::STATIONS[$lineId];

            foreach ($stations as [$id, $name, $lat, $lon]) {
                Station::create(['id' => $id, 'line_id' => $lineId, 'name' => $name, 'lat' => $lat, 'lon' => $lon]);
            }

            $first = $stations[0][1];
            $last = end($stations)[1];

            foreach (static::MINUTES[$lineId] as $i => $minutes) {
                foreach ([[0, $i, $i + 1, "From {$first} to {$last}"], [1, $i + 1, $i, "From {$last} to {$first}"]] as [$direction, $from, $to, $headsign]) {
                    Segment::create([
                        'line_id' => $lineId,
                        'direction_id' => $direction,
                        'headsign' => $headsign,
                        'from_station_id' => $stations[$from][0],
                        'to_station_id' => $stations[$to][0],
                        'seconds' => $minutes * 60,
                    ]);
                }
            }

            foreach (static::HEADWAYS as $serviceId => $periods) {
                foreach ($periods as [$start, $end, $minutes]) {
                    foreach ([0, 1] as $direction) {
                        Headway::create([
                            'line_id' => $lineId,
                            'direction_id' => $direction,
                            'service_id' => $serviceId,
                            'start_seconds' => $start * 3600,
                            'end_seconds' => $end * 3600,
                            'headway_seconds' => $minutes * 60,
                        ]);
                    }
                }
            }
        }
    }
}
