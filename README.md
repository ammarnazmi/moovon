# Moovon

A journey planner for the Klang Valley rail network: LRT, MRT, Monorail, BRT, KTM Komuter and the ERL (KLIA Ekspres and KLIA Transit).

Pick a start station, a destination and a time to leave. Moovon shows a few route options. Each option has every ride, wait and walk between platforms, the direction to travel ("towards Sentul Timur") and a map.

Live: https://moovon-nine.vercel.app

## Features

- **Route options:** the fastest route, plus the best route on each line that serves the start or the destination, and the one with fewest transfers.
- **Sort** by fastest or by fewest transfers.
- **Realistic waits:** each train's wait is half its headway (time between trains) at the moment you reach the platform, so late-night trips are slower than peak-hour ones.
- **Station search** by name, or by line name (`Kelana Masjid` finds Masjid Jamek).
- **Map** of the chosen route, drawn with Leaflet and OpenStreetMap.
- **Phone layout:** route cards you can swipe between.

## How it works

| Part | Where |
|---|---|
| Timetable import | `app/Console/Commands/GtfsImportCommand.php` downloads GTFS files from data.gov.my and stores lines, stations, segments (station to next station) and headways in SQLite. |
| ERL data | `database/seeders/ErlSeeder.php`. data.gov.my has no ERL feed, so its times are typed in from kliaekspres.com. |
| Route finding | `app/Services/RouteFinderService.php`. Dijkstra's shortest path over stations, counting ride time, waits and walks between nearby platforms (up to 350 m). |
| Page | `app/Http/Controllers/JourneyController.php` and `resources/views/journey/`. Blade, Bootstrap 4, Alpine.js and select2, all from CDNs, so there is no front-end build step. |

The route network is cached after the import. Run `php artisan gtfs:import` again whenever the data changes.

## Requirements

- PHP 8.3 or newer, with the `zip` and `pdo_sqlite` extensions
- Composer
- Internet access for the first import (data.gov.my)

## Setup

```sh
git clone https://github.com/ammarnazmi/moovon.git
cd moovon
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan gtfs:import
php artisan serve
```

Then open http://localhost:8000.

## Keeping timetables fresh

- **Locally or on a server with a scheduler:** `routes/console.php` runs `gtfs:import` every Monday at 04:00 Malaysia time. Run `php artisan schedule:work`, or add the usual `schedule:run` cron entry.
- **Vercel:** there is no scheduler, so `.github/workflows/refresh-timetables.yml` redeploys every week and the build imports fresh data. It needs a `VERCEL_DEPLOY_HOOK` secret in the GitHub repo (Vercel → Settings → Git → Deploy Hooks).
- **ERL:** when ERL changes its timetable, update `ErlSeeder.php` by hand.

## Tests

```sh
php artisan test
vendor/bin/pint --test
```

## Deployment

### Vercel (current)

`vercel.json` builds `Dockerfile.vercel` as a container. The image runs the migrations and `gtfs:import` while it builds, so the timetables ship inside it. Sessions are kept in an encrypted cookie, because instances share no disk.

Set `APP_KEY` in the Vercel project's environment variables. Get a key with `php artisan key:generate --show`.

### Render

`render.yaml` and `Dockerfile` deploy to Render's free plan. `docker/start.sh` refreshes the timetables each time the instance starts. Keep the two Dockerfiles in step.

## Data

- Rapid Rail and KTM Komuter: [data.gov.my](https://data.gov.my) GTFS Static (Prasarana and KTMB)
- ERL: [kliaekspres.com](https://www.kliaekspres.com)
- Map: © OpenStreetMap contributors

Times are estimates from published schedules, not live train positions. The feeds have no platform numbers, so Moovon shows the line and direction instead.

## License

MIT. See [LICENSE](LICENSE).
