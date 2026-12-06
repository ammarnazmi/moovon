<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />
        <title>{{ ($_title = view()->getSection('title')) ? $_title . ' – ' : '' }}{{ config('app.name') }}</title>
        {{-- The header's logo mark; keep the two in step --}}
        <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml" />

        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Space+Grotesk:wght@500;600;700&display=swap" />
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css" integrity="sha384-xOolHFLEh07PJGoPkLv1IbcEPTNtaed2xpHsD9ESMhqIYd0nLMwNLD69Npy4HI+N" crossorigin="anonymous" />
        <style>
            body {
                display: flex;
                flex-direction: column;
                min-height: 100vh;
                background: #F3F4F6;
                color: #0F172A;
                font-family: Inter, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            }

            a {
                color: #2B3FD6;
            }

            a:hover {
                color: #1E2DA8;
            }

            .num {
                font-family: 'Space Grotesk', sans-serif;
                font-variant-numeric: tabular-nums;
            }

            .sub {
                margin: 0;
                color: #4B5563;
                font-size: 13px;
                line-height: 20px;
            }

            /* The header and the search band share one dark background */
            .site-top {
                background: #0B1220;
            }

            .site-header {
                color: #FFFFFF;
            }

            .site-header-inner {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                justify-content: space-between;
                gap: 24px;
                max-width: 1280px;
                margin: 0 auto;
                padding: 16px 32px;
            }

            .site-brand {
                display: flex;
                align-items: center;
                gap: 10px;
                color: #FFFFFF;
                font-size: 20px;
                font-weight: 700;
                letter-spacing: -0.01em;
            }

            .site-brand:hover {
                color: #FFFFFF;
                text-decoration: none;
            }

            .site-nav {
                display: flex;
                gap: 4px;
            }

            .site-nav a {
                padding: 10px 14px;
                border-radius: 8px;
                color: #CBD5E1;
                font-size: 14px;
                font-weight: 500;
                transition: background-color 0.15s ease-out;
            }

            .site-nav a:hover,
            .site-nav a[aria-current] {
                color: #FFFFFF;
                text-decoration: none;
            }

            .site-nav a[aria-current] {
                background: rgba(255, 255, 255, 0.1);
                font-weight: 600;
            }

            /* Lighter on hover, so the link shows it can be clicked even as the current page */
            .site-nav a:hover {
                background: rgba(255, 255, 255, 0.2);
            }

            .site-nav a:focus-visible {
                outline: 3px solid #FFFFFF;
                outline-offset: 2px;
            }

            .site-footer {
                margin-top: auto;
                border-top: 1px solid #E5E7EB;
                background: #FFFFFF;
            }

            .site-footer-inner {
                display: flex;
                flex-wrap: wrap;
                justify-content: space-between;
                gap: 16px;
                max-width: 1280px;
                margin: 0 auto;
                padding: 20px 32px;
            }

            @media (max-width: 991.98px) {
                .site-header-inner {
                    padding: 16px 16px 0;
                }

                .site-brand {
                    gap: 8px;
                    font-size: 18px;
                }

                .site-brand svg {
                    width: 24px;
                    height: 24px;
                }

                /* Phones hide the current-page link; the logo already goes home */
                .site-nav a[aria-current] {
                    display: none;
                }

                .site-nav a {
                    padding: 12px 4px;
                    font-size: 13px;
                    font-weight: 600;
                }

                .site-footer-inner {
                    padding: 20px 16px 96px;
                }
            }
        </style>
        @stack('css')
    </head>
    <body>
        {{-- The header and the page's top band (the search) share one photo background --}}
        <div class="site-top">
        <header class="site-header">
            <div class="site-header-inner">
                <a class="site-brand num" href="{{ route('journey.index') }}">
                    <svg width="28" height="28" viewBox="0 0 28 28" aria-hidden="true"><rect width="28" height="28" rx="8" fill="#2B3FD6" /><path d="M7 19V10l7 6 7-6v9" fill="none" stroke="#FFFFFF" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" /></svg>
                    {{ Str::lower(config('app.name')) }}
                </a>
                <nav class="site-nav" aria-label="{{ __('Main') }}">
                    <a href="{{ route('journey.index') }}" aria-current="page">{{ __('Plan a journey') }}</a>
                </nav>
            </div>
        </header>

        @yield('top')
        </div>

        @yield('content')

        <footer class="site-footer">
            <div class="site-footer-inner">
                <p class="sub">{{ __('Data: Prasarana and KTMB GTFS via data.gov.my; ERL from kliaekspres.com. Times are estimates from published schedules.') }}</p>
            </div>
        </footer>

        @stack('js')
        <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.9/dist/cdn.min.js" integrity="sha384-9Ax3MmS9AClxJyd5/zafcXXjxmwFhZCdsT6HJoJjarvCaAkJlk5QDzjLJm+Wdx5F" crossorigin="anonymous" defer></script>
    </body>
</html>
