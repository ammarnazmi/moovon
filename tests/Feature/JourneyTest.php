<?php

namespace Tests\Feature;

use App\Console\Commands\GtfsImportCommand;
use App\Models\Headway;
use App\Models\Line;
use App\Models\Segment;
use App\Models\Station;
use App\Services\RouteFinderService;
use Carbon\Carbon;
use Database\Seeders\ErlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JourneyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Two lines: A1-A2-A3 and B1-B2, with A2 and B1 an interchange 100 m apart
        foreach (['A', 'B'] as $line) {
            Line::create(['id' => $line, 'code' => "{$line}L", 'name' => "{$line} Line", 'category' => 'LRT', 'color' => '000000', 'text_color' => 'FFFFFF']);
            Headway::create(['line_id' => $line, 'direction_id' => 0, 'service_id' => 'MonFri', 'start_seconds' => 6 * 3600, 'end_seconds' => 23 * 3600, 'headway_seconds' => 240]);
        }

        Station::create(['id' => 'A1', 'line_id' => 'A', 'name' => 'ALPHA', 'lat' => 3.0, 'lon' => 101.0]);
        Station::create(['id' => 'A2', 'line_id' => 'A', 'name' => 'HUB', 'lat' => 3.01, 'lon' => 101.0]);
        Station::create(['id' => 'A3', 'line_id' => 'A', 'name' => 'GAMMA', 'lat' => 3.02, 'lon' => 101.0]);
        Station::create(['id' => 'B1', 'line_id' => 'B', 'name' => 'HUB EAST', 'lat' => 3.01, 'lon' => 101.0009]);
        Station::create(['id' => 'B2', 'line_id' => 'B', 'name' => 'OMEGA', 'lat' => 3.01, 'lon' => 101.02]);

        foreach ([['A', 'A1', 'A2'], ['A', 'A2', 'A3'], ['B', 'B1', 'B2']] as [$line, $from, $to]) {
            Segment::create(['line_id' => $line, 'direction_id' => 0, 'headsign' => "To {$to}", 'from_station_id' => $from, 'to_station_id' => $to, 'seconds' => 120]);
        }
    }

    public function test_it_finds_a_journey_with_a_transfer(): void
    {
        $journey = app(RouteFinderService::class)->find('ALPHA', 'OMEGA', Carbon::parse('2026-12-07 08:00', 'Asia/Kuala_Lumpur'));

        $this->assertSame(['ride', 'walk', 'ride'], array_column($journey['legs'], 'type'));
        $this->assertSame('A2', $journey['legs'][0]['to']->id);
        $this->assertSame(120, $journey['legs'][0]['wait_seconds']);
        // 2 waits of 120 + 2 rides of 120 + walk of 120 base + ~100 m
        $this->assertEqualsWithDelta(120 * 5 + 100, $journey['total_seconds'], 5);
    }

    public function test_it_does_not_wait_again_while_staying_on_the_train(): void
    {
        $journey = app(RouteFinderService::class)->find('ALPHA', 'GAMMA', Carbon::parse('2026-12-07 08:00', 'Asia/Kuala_Lumpur'));

        $this->assertCount(1, $journey['legs']);
        $this->assertSame(2, $journey['legs'][0]['stops']);
        $this->assertSame(['A1', 'A2', 'A3'], array_column($journey['legs'][0]['stations'], 'id'));
        $this->assertSame(120 + 240, $journey['total_seconds']);
    }

    public function test_options_give_one_journey_per_line_at_the_destination_fastest_first(): void
    {
        // OMEGA also gets an A line platform, two stops further than via the B line
        Station::create(['id' => 'A4', 'line_id' => 'A', 'name' => 'OMEGA', 'lat' => 3.01, 'lon' => 101.0201]);
        Segment::create(['line_id' => 'A', 'direction_id' => 0, 'headsign' => 'To A4', 'from_station_id' => 'A3', 'to_station_id' => 'A4', 'seconds' => 600]);

        $options = app(RouteFinderService::class)->options('ALPHA', 'OMEGA', Carbon::parse('2026-12-07 08:00', 'Asia/Kuala_Lumpur'));

        $this->assertSame(['B', 'A'], array_map(fn ($journey) => end($journey['legs'])['line']->id, $options));
        // The A line option rides all the way, never walking onto the A platform from the B one
        $this->assertSame(['ride'], array_column($options[1]['legs'], 'type'));
    }

    public function test_a_journey_ends_at_the_first_platform_of_the_destination(): void
    {
        // Like Salak Tinggi to Bandar Tasik Selatan: GAMMA also has a B line platform, reached by riding past GAMMA to DELTA and back
        Station::create(['id' => 'A4', 'line_id' => 'A', 'name' => 'DELTA', 'lat' => 3.03, 'lon' => 101.0]);
        Station::create(['id' => 'B3', 'line_id' => 'B', 'name' => 'DELTA EAST', 'lat' => 3.03, 'lon' => 101.0009]);
        Station::create(['id' => 'B4', 'line_id' => 'B', 'name' => 'GAMMA', 'lat' => 3.02, 'lon' => 101.05]);
        Segment::create(['line_id' => 'A', 'direction_id' => 0, 'headsign' => 'To A4', 'from_station_id' => 'A3', 'to_station_id' => 'A4', 'seconds' => 120]);
        Segment::create(['line_id' => 'B', 'direction_id' => 0, 'headsign' => 'To B4', 'from_station_id' => 'B3', 'to_station_id' => 'B4', 'seconds' => 120]);

        $options = app(RouteFinderService::class)->options('ALPHA', 'GAMMA', Carbon::parse('2026-12-07 08:00', 'Asia/Kuala_Lumpur'));

        $this->assertSame([['ride']], array_map(fn ($journey) => array_column($journey['legs'], 'type'), $options));
    }

    public function test_routes_can_be_sorted_by_fewest_transfers(): void
    {
        // OMEGA also gets an A line platform: a slower ride with no change
        Station::create(['id' => 'A4', 'line_id' => 'A', 'name' => 'OMEGA', 'lat' => 3.01, 'lon' => 101.0201]);
        Segment::create(['line_id' => 'A', 'direction_id' => 0, 'headsign' => 'To A4', 'from_station_id' => 'A3', 'to_station_id' => 'A4', 'seconds' => 600]);
        $search = ['from' => 'ALPHA', 'to' => 'OMEGA', 'at' => '08:00'];

        $this->assertSame([1, 0], array_column($this->getJson(route('journey.index', $search))->json('journeys'), 'transfers'));
        $this->assertSame([0, 1], array_column($this->getJson(route('journey.index', $search + ['sort' => 'transfers']))->json('journeys'), 'transfers'));

        $this->get(route('journey.index', $search + ['sort' => 'transfers']))
            ->assertOk()
            ->assertSee('<input type="hidden" name="sort" value="transfers" />', false);
    }

    public function test_options_include_the_fewest_transfers_journey_even_when_a_walk_in_reaches_its_train_first(): void
    {
        // Like Salak Tinggi to TRX: START-K-BTS-Z-MID-Y-END is fastest, START-K-PJ-Y-END changes once,
        // and the walk-in at MID reaches line Y's platform before the through train from PJ does
        $network = [
            'K' => [['K1', 'START', 1], ['K2', 'PJ', 2], ['K3', 'BTS', 3]],
            'Y' => [['Y1', 'PJ', 2], ['Y2', 'MID', 4], ['Y3', 'END', 5]],
            'Z' => [['Z1', 'BTS', 3], ['Z2', 'MID', 4]],
        ];

        foreach ($network as $line => $stations) {
            Line::create(['id' => $line, 'code' => $line, 'name' => "{$line} Line", 'category' => 'MRT', 'color' => '000000', 'text_color' => 'FFFFFF']);

            foreach ($stations as [$id, $name, $lat]) {
                Station::create(['id' => $id, 'line_id' => $line, 'name' => $name, 'lat' => $lat, 'lon' => 100.0]);
            }
        }

        foreach ([['K', 0, 'K1', 'K2', 60], ['K', 1, 'K1', 'K3', 60], ['Y', 0, 'Y1', 'Y2', 1200], ['Y', 0, 'Y2', 'Y3', 60], ['Z', 0, 'Z1', 'Z2', 60]] as [$line, $direction, $from, $to, $seconds]) {
            Segment::create(['line_id' => $line, 'direction_id' => $direction, 'headsign' => 'x', 'from_station_id' => $from, 'to_station_id' => $to, 'seconds' => $seconds]);
        }

        $options = app(RouteFinderService::class)->options('START', 'END', Carbon::parse('2026-12-07 08:00', 'Asia/Kuala_Lumpur'));

        $this->assertSame([2, 1], array_column($options, 'transfers'));
        $this->assertSame([false, true], array_column($options, 'fewest_transfers'));
        $this->assertSame('PJ', $options[1]['legs'][0]['to']->name);
        // 3 waits of 450 (unknown headway) + 3 rides of 60 + 2 walks of 120
        $this->assertSame(1350 + 180 + 240, $options[0]['total_seconds']);
    }

    public function test_it_returns_null_when_stations_are_not_connected(): void
    {
        Station::create(['id' => 'Z1', 'line_id' => 'B', 'name' => 'ISLAND', 'lat' => 4.0, 'lon' => 102.0]);

        $this->assertNull(app(RouteFinderService::class)->find('ALPHA', 'ISLAND', now()));
    }

    public function test_the_page_shows_the_journey_and_rejects_unknown_stations(): void
    {
        $this->get('/?from=ALPHA&to=OMEGA')->assertOk()->assertSee('A Line')->assertSee('B Line');
        $this->get('/?from=ALPHA&to=NOWHERE')->assertSessionHasErrors('to');
        $this->get('/?from=ALPHA&to=ALPHA')->assertSessionHasErrors('to');
    }

    public function test_the_page_plans_from_the_chosen_leave_time(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 06:00', 'Asia/Kuala_Lumpur'));

        // 08:00 + 2 min wait + 2 min ride + 220 s walk (120 s + 100 m) + 2 min wait + 2 min ride = 8:11:40
        $this->get('/?from=ALPHA&to=OMEGA&at=08:00')->assertOk()->assertSee('8:00 → 8:11 AM');
        $this->get('/?from=ALPHA&to=OMEGA&at=08:10')->assertSessionHasErrors('at');
    }

    public function test_a_station_next_door_is_a_walk_not_a_train_ride(): void
    {
        // HUB EAST is 100 m from HUB, and no train arrives there
        $options = app(RouteFinderService::class)->options('HUB', 'HUB EAST', Carbon::parse('2026-12-07 08:00', 'Asia/Kuala_Lumpur'));

        $this->assertCount(1, $options);
        $this->assertSame(['walk'], array_column($options[0]['legs'], 'type'));
        $this->get('/?from=HUB&to=HUB+EAST')->assertOk()->assertSee('Walk only');
    }

    public function test_each_train_uses_the_headway_when_it_is_boarded(): void
    {
        // B Line stops at 23:00; leaving 22:59 we reach its platform at about 23:03
        $journey = app(RouteFinderService::class)->find('ALPHA', 'OMEGA', Carbon::parse('2026-12-07 22:59', 'Asia/Kuala_Lumpur'));

        $this->assertSame(240, $journey['legs'][0]['headway_seconds']);
        $this->assertNull($journey['legs'][2]['headway_seconds']);
        $this->assertSame(intdiv(RouteFinderService::UNKNOWN_HEADWAY_SECONDS, 2), $journey['legs'][2]['wait_seconds']);
    }

    public function test_a_leave_time_well_before_now_means_tomorrow(): void
    {
        $this->travelTo(Carbon::parse('2026-12-06 22:00', 'Asia/Kuala_Lumpur'));

        // Sunday night, leaving 08:00 is Monday morning
        $this->get('/?from=ALPHA&to=OMEGA&at=08:00')->assertOk()->assertSee('Leaving Mon 8:00 AM')
            ->assertSeeInOrder(['Today · 9:30 PM', 'Today · 11:30 PM', 'Tomorrow · 5:00 AM', 'Tomorrow · 8:00 AM']);
    }

    public function test_form_errors_keep_the_picked_stations_and_explain_themselves(): void
    {
        // Sent back to the previous search, the fields must still show what was picked
        $html = $this->from('/?from=ALPHA&to=OMEGA')->followingRedirects()->get('/?from=ALPHA&to=ALPHA')
            ->assertSee('Choose a different station from where you start.')
            ->getContent();

        // Both fields show ALPHA again, and the earlier OMEGA isn't picked
        $this->assertSame(2, preg_match_all('/<option value="ALPHA"[^>]* selected>/', $html));
        $this->assertSame(0, preg_match_all('/<option value="OMEGA"[^>]* selected>/', $html));

        $this->get('/?from=&to=OMEGA')->assertSessionHasErrors(['from' => 'Choose the station you start from.']);
    }

    public function test_the_map_data_escapes_station_names(): void
    {
        Station::find('A1')->update(['name' => '<b>ALPHA</b>']);

        // Leaflet renders tooltip text as HTML, so the map data (Blade's @json) must carry the name already escaped
        $json = fn ($text) => trim(json_encode($text, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT), '"');

        $this->get('/?' . http_build_query(['from' => '<b>ALPHA</b>', 'to' => 'OMEGA']))
            ->assertOk()
            ->assertSee('"name":"' . $json(e('<b>ALPHA</b>')), false)
            ->assertDontSee('"name":"' . $json('<b>ALPHA'), false);
    }

    public function test_erl_connects_to_the_network_by_station_name(): void
    {
        $this->seed(ErlSeeder::class);
        Station::create(['id' => 'B9', 'line_id' => 'B', 'name' => 'Bandar Tasik Selatan', 'lat' => 3.0, 'lon' => 101.5]);
        Segment::create(['line_id' => 'B', 'direction_id' => 0, 'headsign' => 'To OMEGA', 'from_station_id' => 'B9', 'to_station_id' => 'B2', 'seconds' => 60]);

        $journey = app(RouteFinderService::class)->find('KLIA T2', 'OMEGA', Carbon::parse('2026-12-07 08:00', 'Asia/Kuala_Lumpur'));

        $this->assertSame(['ride', 'walk', 'ride'], array_column($journey['legs'], 'type'));
        $this->assertSame('KT', $journey['legs'][0]['line']->id);
        $this->assertSame(900, $journey['legs'][0]['headway_seconds']);
        $this->assertSame(4, $journey['legs'][0]['stops']);
    }

    public function test_csv_parsing_handles_bom_and_gtfs_times(): void
    {
        $rows = GtfsImportCommand::parseCsv("\xEF\xBB\xBFroute_id,stop_name\r\nAG,\"PUDU, KL\"\r\n");

        $this->assertSame([['route_id' => 'AG', 'stop_name' => 'PUDU, KL']], $rows);
        $this->assertSame(6 * 3600 + 2 * 60 + 3, GtfsImportCommand::toSeconds('6:02:03'));
        $this->assertSame(24 * 3600 + 1800, GtfsImportCommand::toSeconds('24:30:00'));
        $this->assertSame('KL Sentral - redONE', GtfsImportCommand::stationName(' KL SENTRAL - REDONE'));
        $this->assertSame("Dato' Menteri - SA Sentral", GtfsImportCommand::stationName("DATO' MENTERI - SA SENTRAL"));
        $this->assertSame('South Quay-USJ 1', GtfsImportCommand::stationName('SOUTH QUAY-USJ 1'));
        $this->assertSame('UiTM Shah Alam', GtfsImportCommand::stationName('UITM SHAH ALAM'));
        $this->assertSame('SunU-Monash', GtfsImportCommand::stationName('SunU-Monash'));
    }
}
