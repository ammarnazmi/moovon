<?php

namespace Tests\Feature;

use App\Console\Commands\GtfsImportCommand;
use App\Models\Headway;
use App\Models\Line;
use App\Models\Segment;
use App\Models\Station;
use App\Services\RouteFinderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use ZipArchive;

class GtfsImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_imports_rapid_rail_ktm_komuter_and_erl(): void
    {
        Http::fake([
            GtfsImportCommand::PRASARANA_URL => Http::response($this->zip([
                'routes.txt' => "route_id,route_short_name,route_long_name,category,route_color,route_text_color\nAG,AGL,Ampang Line,LRT,e57200,FFFFFF",
                'stops.txt' => "stop_id,stop_name,stop_lat,stop_lon\nAG1,AMPANG,3.1,101.7\nAG2,CAHAYA,3.2,101.7",
                'trips.txt' => "route_id,service_id,trip_id,trip_headsign,direction_id\nAG,MonFri,AGL_0,To Cahaya,0",
                'stop_times.txt' => "\xEF\xBB\xBFroute_id,trip_id,arrival_time,departure_time,stop_id,stop_sequence\nAGL,AGL_0,6:00:00,6:00:00,AG1,1\nAGL,AGL_0,6:02:00,6:02:00,AG2,2",
                'frequencies.txt' => "trip_id,start_time,end_time,headway_secs\nAGL_0,6:00:00,9:00:00,180",
            ])),
            GtfsImportCommand::KTMB_URL => Http::response($this->zip([
                'routes.txt' => "route_id,route_short_name,route_color,route_text_color\nKC05_KB18,Seremban Line,3C5A9F,FFFFFF\nETS,ETS,000000,FFFFFF",
                'stops.txt' => "stop_id,stop_name,stop_lat,stop_lon\n19100,KL SENTRAL,3.13,101.68\n19200,PERHENTIAN MIDVALLEY,3.12,101.67\n19300,SEPUTEH,3.11,101.68",
                // Two full trips at 7am and one short-turn at 8am; the KL Sentral to Mid Valley times are 4, 6 and 5 minutes
                'trips.txt' => "route_id,service_id,trip_id,direction_id\nKC05_KB18,komuter_weekday,1,0\nKC05_KB18,komuter_weekday,2,0\nKC05_KB18,komuter_weekday,3,0\nETS,ets,9,0",
                'stop_times.txt' => implode("\n", [
                    'trip_id,arrival_time,departure_time,stop_id,stop_sequence',
                    '1,07:00:00,07:00:00,19100,1', '1,07:04:00,07:04:00,19200,2', '1,07:10:00,07:10:00,19300,3',
                    '2,07:30:00,07:30:00,19100,1', '2,07:36:00,07:36:00,19200,2', '2,07:42:00,07:42:00,19300,3',
                    '3,08:15:00,08:15:00,19100,1', '3,08:20:00,08:20:00,19200,2',
                    '9,09:00:00,09:00:00,19100,1', '9,10:00:00,10:00:00,19300,2',
                ]),
                'calendar.txt' => "service_id,monday,tuesday,wednesday,thursday,friday,saturday,sunday\nkomuter_weekday,1,1,1,1,1,0,0\nets,1,1,1,1,1,1,1",
            ])),
        ]);

        // A network cached before the import must not outlive it
        Cache::forever(RouteFinderService::CACHE_KEY, ['stations' => [], 'lines' => [], 'edges' => []]);

        $this->artisan('gtfs:import')->assertSuccessful();

        $this->assertCount(Station::count(), Cache::get(RouteFinderService::CACHE_KEY)['stations']);
        // The feed says e57200; the line takes Moovit's colour
        $this->assertSame('EB7203', Line::find('AG')->color);

        $this->assertSame('Mid Valley', Station::find('19200-SRL')->name);
        $this->assertNull(Station::find('19100-ETS'), 'Only Klang Valley Komuter lines are imported');

        $segment = Segment::where('from_station_id', '19100-SRL')->sole();
        $this->assertSame(['19200-SRL', 300, 'To Seputeh'], [$segment->to_station_id, $segment->seconds, $segment->headsign]);

        $headways = Headway::where('line_id', 'KC05_KB18')->orderBy('start_seconds')->get();
        $this->assertSame(['MonFri'], $headways->pluck('service_id')->unique()->values()->all());
        $this->assertSame([[7 * 3600, 1800], [8 * 3600, 3600]], $headways->map(fn ($h) => [$h->start_seconds, $h->headway_seconds])->all());

        $this->assertSame(180, Headway::where('line_id', 'AG')->value('headway_seconds'));
        $this->assertTrue(Station::where('line_id', 'KT')->exists(), 'ERL is seeded after the feeds');
    }

    protected function zip(array $files): string
    {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);

        foreach ($files as $name => $contents) {
            $zip->addFromString($name, $contents);
        }

        $zip->close();
        $contents = file_get_contents($path);
        unlink($path);

        return $contents;
    }
}
