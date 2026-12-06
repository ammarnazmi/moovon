<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />
        <title>{{ ($_title = view()->getSection('title')) ? $_title . ' – ' : '' }}{{ config('app.name') }}</title>

        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css" integrity="sha384-xOolHFLEh07PJGoPkLv1IbcEPTNtaed2xpHsD9ESMhqIYd0nLMwNLD69Npy4HI+N" crossorigin="anonymous" />
        @stack('css')
    </head>
    <body class="bg-light">
        <nav class="navbar navbar-dark bg-dark mb-4">
            <div class="container">
                <a class="navbar-brand font-weight-bold" href="{{ route('journey.index') }}">{{ config('app.name') }}</a>
            </div>
        </nav>

        <main role="main" class="mb-4">
            <div class="container">
                <div class="row">
                    @yield('content')
                </div>
            </div>
        </main>

        <footer class="py-3 text-center text-muted small">
            {{ __('Data: Prasarana and KTMB GTFS via data.gov.my; ERL from kliaekspres.com. Times are estimates from published schedules.') }}
        </footer>

        @stack('js')
        <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.9/dist/cdn.min.js" integrity="sha384-9Ax3MmS9AClxJyd5/zafcXXjxmwFhZCdsT6HJoJjarvCaAkJlk5QDzjLJm+Wdx5F" crossorigin="anonymous" defer></script>
    </body>
</html>
