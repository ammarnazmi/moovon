@extends('layout')

@section('title', __('Plan a journey'))

@push('css')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css" integrity="sha384-sHL9NAb7lN7rfvG5lfHpm643Xkcjzp4jFvuavGOndn6pjVqS6ny56CAt3nsEVT4H" crossorigin="anonymous" />
    <link rel="stylesheet" href="{{ asset('views/journey/index.css') }}?v={{ filemtime(resource_path('views/journey/index.css')) }}" />
@endpush

@php
    $minutes = fn (int $seconds) => __(':count min', ['count' => (int) ceil($seconds / 60)]);
    // A train on it runs no service when it's boarded, e.g. after the last train of the night
    $noService = fn (array $journey) => collect($journey['legs'])->contains(fn ($leg) => $leg['type'] === 'ride' && !$leg['headway_seconds']);
    // From the clock times shown, so the minutes always match "7:58 → 9:00"
    $duration = fn (array $journey) => (int) $journey['arrive_at']->copy()->subSeconds($journey['total_seconds'])->startOfMinute()->diffInMinutes($journey['arrive_at']->copy()->startOfMinute());
    // "From KL Sentral to KLIA T2" and "To Tanjong Malim" both become the station the train heads to
    $towards = fn (string $headsign) => preg_replace('/^(?:from .+ )?to /i', '', $headsign);
    // The hour and its AM/PM apart, so phones can drop the AM/PM like the mobile mockup
    $clock = fn ($time) => $time->format('g:i') . '<span class="tm-ampm"> ' . $time->format('A') . '</span>';
@endphp

@section('top')
    <section class="search-band">
        <form class="search-card" method="GET" action="{{ route('journey.index') }}" x-data="JourneyForm" x-on:submit="search()" novalidate>
            <div class="search-stations">
                <div class="search-group">
                    <label for="from" class="search-label">{{ __('From') }}</label>
                    <div @class(['search-field', 'is-invalid' => $errors->has('from')])>
                        <span class="search-origin" aria-hidden="true"></span>
                        <x-select2 name="from" :options="$places" :keywords="$keywords" :selection-labels="$places->keys()->combine($places->keys())" :placeholder="__('Choose a station')" :selected="old('from', request('from'))" required />
                        <span class="search-lines">
                            @foreach ($lines as $line)
                                <x-line-icon :line="$line" size="sm" x-show="lines.from.slice(0, 2).includes({{ Js::from($line->id) }})" x-cloak />
                            @endforeach
                            {{-- Two icons at most, so a big interchange (KL Sentral has 5 lines) leaves room for the name --}}
                            <span class="search-lines-more" x-show="lines.from.length > 2" x-text="'+' + (lines.from.length - 2)" x-bind:title="lines.from.length - 2 + ' ' + @js(__('more lines'))" x-cloak></span>
                        </span>
                    </div>
                    @error('from')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                </div>

                <button type="button" class="search-swap" aria-label="{{ __('Swap from and to') }}" x-on:click="swap()">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 4v16M3 8l4-4 4 4M17 20V4M21 16l-4 4-4-4" /></svg>
                </button>

                <div class="search-group">
                    <label for="to" class="search-label">{{ __('To') }}</label>
                    <div @class(['search-field', 'is-invalid' => $errors->has('to')])>
                        <svg width="14" height="14" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a7 7 0 0 0-7 7c0 5 7 13 7 13s7-8 7-13a7 7 0 0 0-7-7z" fill="currentColor" /></svg>
                        <x-select2 name="to" :options="$places" :keywords="$keywords" :selection-labels="$places->keys()->combine($places->keys())" :placeholder="__('Choose a station')" :selected="old('to', request('to'))" required />
                        <span class="search-lines">
                            @foreach ($lines as $line)
                                <x-line-icon :line="$line" size="sm" x-show="lines.to.slice(0, 2).includes({{ Js::from($line->id) }})" x-cloak />
                            @endforeach
                            {{-- Two icons at most, so a big interchange (KL Sentral has 5 lines) leaves room for the name --}}
                            <span class="search-lines-more" x-show="lines.to.length > 2" x-text="'+' + (lines.to.length - 2)" x-bind:title="lines.to.length - 2 + ' ' + @js(__('more lines'))" x-cloak></span>
                        </span>
                    </div>
                    @error('to')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            <div class="search-group search-leave">
                <label for="at" class="search-label">{{ __('Leave') }}</label>
                <div @class(['search-field', 'is-invalid' => $errors->has('at')])>
                    <svg class="search-leave-clock" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" /></svg>
                    <x-select2 name="at" data-minimum-results-for-search="-1" :options="['' => __('Now · :time', ['time' => $now->format('D g:i A')])] + $leaveTimes->all()" :selected="old('at', request('at'))" />
                    <svg class="search-leave-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg>
                </div>
                @error('at')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            {{-- Not disabled while busy: the browser's Stop button would leave it stuck, and searching again is harmless --}}
            {{-- While busy the label stays (invisible) so the button keeps its size, and the spinner sits on top --}}
            {{-- A new search keeps the chosen order --}}
            @if (request('sort') === 'transfers')
                <input type="hidden" name="sort" value="transfers" />
            @endif

            <button type="submit" class="search-submit" x-bind:aria-busy="searching">
                <span class="search-submit-label">{{ __('Find routes') }}</span>
                <span class="spinner" x-show="searching" x-cloak aria-hidden="true"></span>
                <span class="sr-only" x-show="searching" x-cloak>{{ __('Finding routes…') }}</span>
            </button>
        </form>
    </section>
@endsection

@section('content')

    @if ($journeys)
        @php
            $fastestSeconds = min(array_column($journeys, 'total_seconds'));
        @endphp
        <main class="journey-main" x-data="JourneyResults">
            <section class="journey-results" aria-label="{{ __('Route options') }}">
                <div class="results-head">
                    <h1>{{ trans_choice(':count route|:count routes', count($journeys)) }} · {{ request('from') }} → {{ request('to') }}</h1>
                    <span class="sub">{{ __('Leaving :time · estimates from published schedules', ['time' => $journeys[0]['arrive_at']->copy()->subSeconds($journeys[0]['total_seconds'])->format('D g:i A')]) }}</span>
                </div>

                @if (count($journeys) > 1)
                    <nav class="route-sort" aria-label="{{ __('Sort routes') }}">
                        <a href="{{ request()->fullUrlWithQuery(['sort' => null]) }}" @if (!$sort) aria-current="true" @endif>{{ __('Fastest') }}</a>
                        <a href="{{ request()->fullUrlWithQuery(['sort' => 'transfers']) }}" @if ($sort) aria-current="true" @endif>{{ __('Fewest transfers') }}</a>
                    </nav>
                @endif

                {{-- Phones: the options as tabs-like buttons above one timeline; none needed for one route --}}
                {{-- Arrows and an edge fade show only on a side with more routes to swipe to --}}
                <div @class(['route-tabs-wrap', 'd-none' => count($journeys) === 1]) x-bind:class="{ 'has-more-left': tabsLeft, 'has-more-right': tabsRight }">
                <button type="button" class="route-tabs-arrow is-left" x-show="tabsLeft" x-cloak x-on:click="scrollTabs(-1)" aria-label="{{ __('Earlier routes') }}">
                    <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" /></svg>
                </button>
                <div class="route-tabs" role="group" aria-label="{{ __('Route options') }}" x-ref="tabs" x-on:scroll.debounce.50ms="updateTabs()">
                    @foreach ($journeys as $journey)
                        <button type="button" @class(['route-tab', 'is-selected' => $loop->first]) x-bind:class="{ 'is-selected': selected === {{ $loop->index }} }" x-bind:aria-pressed="selected === {{ $loop->index }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" x-on:click="select({{ $loop->index }})">
                            <span class="route-tab-top">
                                <span class="num route-tab-time">{{ $duration($journey) }}<small>{{ __('min') }}</small></span>
                                @if ($journey['total_seconds'] === $fastestSeconds && count($journeys) > 1)
                                    <span class="pill pill-fastest">{{ __('Fastest') }}</span>
                                @endif
                                @if ($noService($journey))
                                    <span class="pill pill-warning">{{ __('No service') }}</span>
                                @endif
                            </span>
                            <span class="route-icons">
                                @foreach (collect($journey['legs'])->where('type', 'ride')->pluck('line')->unique('id') as $line)
                                    <x-line-icon :line="$line" size="sm" />
                                @endforeach
                            </span>
                            <span class="sub d-block">{{ __('Arrive :time', ['time' => $journey['arrive_at']->format('g:i A')]) }}</span>
                        </button>
                    @endforeach
                </div>
                <button type="button" class="route-tabs-arrow is-right" x-show="tabsRight" x-cloak x-on:click="scrollTabs(1)" aria-label="{{ __('More routes') }}">
                    <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l6 6-6 6" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" /></svg>
                </button>
                </div>

                @foreach ($journeys as $journey)
                    @php
                        $index = $loop->index;
                        $rides = collect($journey['legs'])->where('type', 'ride')->values();
                        // None when the whole journey is a short walk to a station next door
                        $lastLine = $rides->last()['line'] ?? null;
                        $start = $journey['arrive_at']->copy()->subSeconds($journey['total_seconds']);
                        $startFormat = $start->format('A') === $journey['arrive_at']->format('A') ? 'g:i' : 'g:i A';
                        $summary = $journey['transfers']
                            ? trans_choice(':count transfer|:count transfers', $journey['transfers']) . ' · ' . __('via :station', ['station' => $rides[1]['from']->name])
                            : ($lastLine ? __('No transfers') : __('Walk only'));
                        $time = $start->copy();
                        $previousColor = null;
                    @endphp

                    <article @class(['route-card', 'is-selected' => $loop->first]) x-bind:class="{ 'is-selected': selected === {{ $index }} }">
                        <div class="route-summary">
                            <div>
                                <div class="route-pills">
                                    <span class="num route-time">{{ $duration($journey) }}<small>{{ __('min') }}</small></span>
                                    @if ($journey['total_seconds'] === $fastestSeconds && count($journeys) > 1)
                                        <span class="pill pill-fastest">{{ __('Fastest') }}</span>
                                    @endif
                                    @if ($journey['fewest_transfers'])
                                        <span class="pill pill-transfers">{{ __('Fewest transfers') }}</span>
                                    @endif
                                    @if ($noService($journey))
                                        <span class="pill pill-warning">{{ __('Some trains not running') }}</span>
                                    @endif
                                </div>
                                <p class="sub route-via">{{ $summary }}</p>
                            </div>
                            <div class="route-when">
                                <div class="num route-clock">{{ $start->format($startFormat) }} → {{ $journey['arrive_at']->format('g:i A') }}</div>
                                @if ($lastLine)
                                    <p class="sub" x-show="selected === {{ $index }}" @if (!$loop->first) x-cloak @endif>{{ __('Arrive by :category :line', ['category' => $lastLine->category, 'line' => $lastLine->name]) }}</p>
                                @endif
                                <div class="route-icons" x-show="selected !== {{ $index }}" @if ($loop->first) x-cloak @endif>
                                    @foreach ($rides->pluck('line')->unique('id') as $line)
                                        <x-line-icon :line="$line" size="sm" />
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <div class="route-summary-mobile">
                            <h2>{{ $summary }}</h2>
                            <span class="num">{{ $start->format('g:i') }} → {{ $journey['arrive_at']->format('g:i') }}</span>
                        </div>

                        <div class="time-bar" aria-hidden="true">
                            @foreach ($journey['legs'] as $leg)
                                @if ($leg['type'] === 'ride')
                                    @if ($leg['wait_seconds'])
                                        <span class="time-bar-wait" style="flex: {{ $leg['wait_seconds'] }}"></span>
                                    @endif
                                    <span style="flex: {{ $leg['seconds'] }}; background: #{{ $leg['line']->color }}"></span>
                                @else
                                    <span class="time-bar-walk" style="flex: {{ $leg['seconds'] }}"></span>
                                @endif
                            @endforeach
                        </div>

                        {{-- Enter only: the card being closed hides at once, so two timelines never show together and the page doesn't jump twice --}}
                        <ol class="timeline" x-show="selected === {{ $index }}" x-transition:enter="reveal" x-transition:enter-start="reveal-from" x-transition:enter-end="reveal-to" @if (!$loop->first) x-cloak @endif>
                            @foreach ($journey['legs'] as $leg)
                                @if ($leg['type'] === 'ride')
                                    @php
                                        $time->addSeconds($leg['wait_seconds']);
                                        $previousColor = $leg['line']->color;
                                    @endphp
                                    <li class="tl" style="--line-color: #{{ $leg['line']->color }}">
                                        <span class="tm">{!! $clock($time) !!}</span>
                                        <span class="tl-node" aria-hidden="true"><span class="tl-dot"></span><span class="tl-rail"></span></span>
                                        <div class="tl-body">
                                            <div class="tl-station">{{ $leg['from']->name }}</div>
                                            <div class="tl-line">
                                                <x-line-icon :line="$leg['line']" />
                                                <span class="tl-line-name">{{ $leg['line']->name }} <span class="tl-code">{{ $leg['line']->code }}</span></span>
                                                <span class="sub">{{ __('towards :station', ['station' => $towards($leg['headsign'])]) }}</span>
                                            </div>
                                            <p class="sub tl-meta">
                                                @if ($leg['headway_seconds'])
                                                    {{ __('Every :interval · wait about :wait', ['interval' => $minutes($leg['headway_seconds']), 'wait' => $minutes($leg['wait_seconds'])]) }} ·
                                                @else
                                                    <span class="text-danger">{{ __('No scheduled service at this time') }}</span> ·
                                                @endif
                                                {{ trans_choice(':count stop|:count stops', $leg['stops']) }}, {{ $minutes($leg['seconds']) }}
                                            </p>

                                            @if (count($leg['stations']) > 2)
                                                <div x-data="{ open: false }">
                                                    <button type="button" class="link-button" x-on:click="open = !open" x-bind:aria-expanded="open" aria-expanded="false">
                                                        <span x-text="open ? @js(__('Hide :count stops ▴', ['count' => $leg['stops']])) : @js(__('Show :count stops ▾', ['count' => $leg['stops']]))">{{ __('Show :count stops ▾', ['count' => $leg['stops']]) }}</span>
                                                    </button>
                                                    <ol class="tl-stops" x-show="open" x-transition:enter="reveal" x-transition:enter-start="reveal-from" x-transition:enter-end="reveal-to" x-cloak>
                                                        @foreach ($leg['stations'] as $station)
                                                            <li @class(['is-end' => $loop->first || $loop->last])>{{ $station->name }}</li>
                                                        @endforeach
                                                    </ol>
                                                </div>
                                            @endif
                                        </div>
                                    </li>
                                @else
                                    <li class="tl tl-walk" style="--line-color: #{{ $previousColor ?? '9CA3AF' }}">
                                        <span class="tm">{!! $clock($time) !!}</span>
                                        <span class="tl-node" aria-hidden="true"><span class="tl-dot"></span><span class="tl-rail"></span></span>
                                        <div class="tl-body">
                                            <div class="tl-station">{{ $leg['from']->name }}</div>
                                            <div class="tl-walk-box">
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="13" cy="4" r="2" /><path d="M9 21l2-6 3 3v3M11 15l1-5 4 3 3 1M12 10L8 12l-1 4" /></svg>
                                                <span>{!! __('Walk :time to :station', ['time' => e($minutes($leg['seconds'])), 'station' => '<b>' . e($leg['to']->name) . '</b>']) !!} ({{ $leg['to']->line->code }})</span>
                                            </div>
                                        </div>
                                    </li>
                                @endif
                                @php
                                    $time->addSeconds($leg['seconds']);
                                @endphp
                            @endforeach
                            <li class="tl tl-arrive" style="--line-color: #{{ $lastLine?->color ?? '9CA3AF' }}">
                                <span class="tm">{!! $clock($time) !!}</span>
                                <span class="tl-node" aria-hidden="true"><span class="tl-dot"></span></span>
                                <div class="tl-body">
                                    <div class="tl-station">{{ end($journey['legs'])['to']->name }}</div>
                                    <p class="sub">{{ __('Arrive') }}</p>
                                </div>
                            </li>
                        </ol>

                        <button type="button" class="link-button stretched-link" x-show="selected !== {{ $index }}" @if ($loop->first) x-cloak @endif x-on:click="select({{ $index }})">{{ __('Show steps') }}</button>
                    </article>
                @endforeach

                <p class="sub results-note">{{ __('Times are estimates from published schedules.') }}</p>
            </section>

            {{-- Beside the results on desktop; on phones (and with "Expand map") a full-screen dialog --}}
            <aside class="map-panel" x-bind:class="{ 'is-open': open }" aria-label="{{ __('Route map') }}" x-bind:role="open ? 'dialog' : null" x-bind:aria-modal="open ? 'true' : null" x-on:keydown.escape.window="close()" x-trap="open">
                <div class="map-panel-head" x-show="open" x-cloak>
                    <h2 id="journey-map-title">{{ __('Route map') }}</h2>
                    <button type="button" class="map-close" aria-label="{{ __('Close map') }}" x-on:click="close()">&times;</button>
                </div>
                <button type="button" class="map-expand" x-show="!open" x-on:click="openMap()">{{ __('Expand map') }}</button>
                <div class="journey-map" x-ref="map"></div>
                {{-- Shown while map tiles download, e.g. the first time the map opens on a phone --}}
                <div class="map-loading" x-show="mapLoading" x-cloak role="status">
                    <span class="spinner" aria-hidden="true"></span>
                    <span class="sr-only">{{ __('Loading map…') }}</span>
                </div>
            </aside>

            <button type="button" class="map-fab" x-show="!open" x-on:click="openMap()">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 4L3 6v14l6-2 6 2 6-2V4l-6 2-6-2zM9 4v14M15 6v14" /></svg>
                {{ __('Show map') }}
            </button>
        </main>
    @elseif ($searched)
        <main class="journey-main">
            <div class="journey-results">
                <div class="alert alert-warning mb-0">{{ __('No route found from :from to :to. Try a nearby station or another leave time.', ['from' => request('from'), 'to' => request('to')]) }}</div>
            </div>
        </main>
    @endif

    <section id="lines" class="lines" aria-labelledby="lines-heading">
        <h2 id="lines-heading">{{ __('Lines') }}</h2>
        <ul class="lines-grid">
            @foreach ($lines as $line)
                <li>
                    <x-line-icon :line="$line" />
                    <div>
                        <div class="lines-code">{{ $line->code }}</div>
                        <div class="sub">{{ $line->name }}</div>
                    </div>
                </li>
            @endforeach
        </ul>
    </section>
@endsection

@push('js')
    {{-- Focus plugin for x-trap; must load before Alpine itself --}}
    <script src="https://cdn.jsdelivr.net/npm/@alpinejs/focus@3.14.9/dist/cdn.min.js" integrity="sha384-bKXNU7o2Y3Uk/F2PB6U0bMyGZf6pLDnePM70U7sTE3cXUQ+JLgzrr/kwipEh0p23" crossorigin="anonymous" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js" integrity="sha384-cxOPjt7s7Iz04uaHJceBmS+qpjv2JkIHNVcuOrM+YHwZOmJGBXI00mdUXEq65HTH" crossorigin="anonymous"></script>
    @php
        // Per option, its legs as coloured lines through station coordinates
        $mapJourneys = collect($journeys)->map(fn ($journey) => collect($journey['legs'])->map(fn ($leg) => [
            'walk' => $leg['type'] === 'walk',
            'color' => $leg['type'] === 'walk' ? '#6c757d' : '#' . $leg['line']->color,
            'stations' => collect($leg['stations'] ?? [$leg['from'], $leg['to']])->map(fn ($station) => [
                // Escaped because Leaflet tooltips render text as HTML
                'name' => e($station->name),
                'lat' => (float) $station->lat,
                'lon' => (float) $station->lon,
            ]),
        ]));
    @endphp
    <script>
        window.PageData = { journeys: @json($mapJourneys), stationLines: @json($stationLines) };
    </script>
    <script src="{{ asset('views/journey/index.js') }}?v={{ filemtime(resource_path('views/journey/index.js')) }}"></script>
@endpush
