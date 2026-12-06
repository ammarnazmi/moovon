@extends('layout')

@section('title', __('Plan a journey'))

@push('css')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css" integrity="sha384-sHL9NAb7lN7rfvG5lfHpm643Xkcjzp4jFvuavGOndn6pjVqS6ny56CAt3nsEVT4H" crossorigin="anonymous" />
    <link rel="stylesheet" href="{{ asset('views/journey/index.css') }}" />
@endpush

@php
    $minutes = fn (int $seconds) => trans_choice(':count min|:count mins', (int) ceil($seconds / 60));
@endphp

@section('content')
    <aside class="col-lg-4 order-2 order-lg-1">
        <div class="card shadow-sm mb-4 journey-legend">
            <div class="card-body">
                <h2 class="h6 font-weight-bold mb-3">{{ __('Line codes') }}</h2>
                <table class="table table-sm mb-0">
                    <thead class="sr-only">
                        <tr>
                            <th scope="col">{{ __('Code') }}</th>
                            <th scope="col">{{ __('Line') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($lines as $line)
                            <tr>
                                <td class="align-middle">
                                    <x-line-icon :line="$line" />
                                </td>
                                <td class="align-middle small">
                                    <div class="font-weight-bold">{{ $line->code }}</div>
                                    {{ $line->name }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </aside>

    <div class="col-lg-8 order-1 order-lg-2">
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <h1 class="h4 mb-3">{{ __('Plan your MRT, LRT, KTM and ERL journey') }}</h1>

                <form method="GET" action="{{ route('journey.index') }}" x-data="JourneyForm">
                    <div class="form-group">
                        <label for="from" class="font-weight-bold">{{ __('From') }}</label>
                        <x-select2 name="from" :options="$places" :keywords="$keywords" :placeholder="__('Choose a station')" :selected="request('from')" @class(['is-invalid' => $errors->has('from')]) required />
                        @error('from')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="text-center mb-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary" x-on:click="swap()">⇅ {{ __('Swap') }}</button>
                    </div>

                    <div class="form-group">
                        <label for="to" class="font-weight-bold">{{ __('To') }}</label>
                        <x-select2 name="to" :options="$places" :keywords="$keywords" :placeholder="__('Choose a station')" :selected="request('to')" @class(['is-invalid' => $errors->has('to')]) required />
                        @error('to')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">{{ __('Find route') }}</button>
                </form>
            </div>
        </div>

        <div x-data="JourneyResults">
        @if ($journeys)
            <h2 class="h6 text-muted mb-3">{{ trans_choice(':count route option|:count route options', count($journeys)) }}</h2>
        @endif

        @foreach ($journeys as $journey)
            @php
                $arrivalLine = end($journey['legs'])['line'];
            @endphp

            <div class="card shadow-sm mb-3">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-baseline">
                        <h3 class="h5 mb-0">
                            {{ $minutes($journey['total_seconds']) }}
                            @if ($loop->first && count($journeys) > 1)
                                <span class="badge badge-success align-middle">{{ __('Fastest') }}</span>
                            @endif
                            @if ($journey['fewest_transfers'] && count($journeys) > 1)
                                <span class="badge badge-info align-middle">{{ __('Fewest transfers') }}</span>
                            @endif
                        </h3>
                        <span class="text-muted">
                            {{ __('Arrive around :time', ['time' => $journey['arrive_at']->format('g:i A')]) }}
                            <button type="button" class="btn btn-sm btn-outline-primary ml-2" x-on:click="show({{ $loop->index }}, @js(__('Route option :number · :time', ['number' => $loop->iteration, 'time' => $minutes($journey['total_seconds'])])))">{{ __('Map') }}</button>
                        </span>
                    </div>
                    <div class="small text-muted mb-3">
                        {{ $journey['transfers'] ? trans_choice(':count transfer|:count transfers', $journey['transfers']) : __('No transfers') }} ·
                        {{ __('Arrive by :category :line', ['category' => $arrivalLine->category, 'line' => $arrivalLine->name]) }}
                    </div>

                    <ol class="journey-legs list-unstyled mb-0">
                        @foreach ($journey['legs'] as $leg)
                            @if ($leg['type'] === 'ride')
                                <li class="journey-leg" style="--line-color: #{{ $leg['line']->color }}">
                                    <div class="d-flex align-items-center">
                                        <x-line-icon :line="$leg['line']" class="mr-2" />
                                        <div>
                                            <div class="small text-muted">{{ $leg['line']->category }} {{ $leg['line']->name }} ({{ $leg['line']->code }})</div>
                                            <div class="font-weight-bold">{{ $leg['from']->name }} → {{ $leg['to']->name }}</div>
                                        </div>
                                    </div>
                                    <div class="small text-muted" x-data="{ open: false }">
                                        {{ $leg['headsign'] }} ·
                                        <button type="button" class="btn btn-link btn-sm p-0 align-baseline" x-on:click="open = !open" x-bind:aria-expanded="open">
                                            {{ trans_choice(':count stop|:count stops', $leg['stops']) }}
                                            <span x-text="open ? '▴' : '▾'">▾</span>
                                        </button>
                                        · {{ $minutes($leg['seconds']) }}

                                        <ol class="journey-stops list-unstyled my-2" x-show="open" x-cloak>
                                            @foreach ($leg['stations'] as $station)
                                                <li @class(['font-weight-bold text-body' => $loop->first || $loop->last])>{{ $station->name }}</li>
                                            @endforeach
                                        </ol>
                                    </div>
                                    <div class="small text-muted">
                                        @if ($leg['headway_seconds'])
                                            {{ __('Train every :interval, wait about :wait', ['interval' => $minutes($leg['headway_seconds']), 'wait' => $minutes($leg['wait_seconds'])]) }}
                                        @else
                                            <span class="text-danger">{{ __('No scheduled service at this time') }}</span>
                                        @endif
                                    </div>
                                </li>
                            @else
                                <li class="journey-leg journey-leg-walk">
                                    <div>🚶 {{ __('Walk to :station (:line)', ['station' => $leg['to']->name, 'line' => $leg['to']->line->code]) }}</div>
                                    <div class="small text-muted">{{ __('About :time', ['time' => $minutes($leg['seconds'])]) }}</div>
                                </li>
                            @endif
                        @endforeach
                    </ol>
                </div>
            </div>
        @endforeach

        @if ($journeys)
            <div class="modal" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="journey-map-title" x-bind:class="{ 'd-block': open }" x-on:click.self="close()" x-on:keydown.escape.window="close()" x-trap="open">
                <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="journey-map-title" x-text="title"></h5>
                            <button type="button" class="close" aria-label="{{ __('Close') }}" x-on:click="close()">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="modal-body p-0">
                            <div class="journey-map" x-ref="map"></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-backdrop show" x-show="open" x-cloak></div>
        @endif
        </div>

        @if ($searched && !$journeys)
            <div class="alert alert-warning">{{ __('No route found between these stations.') }}</div>
        @endif
    </div>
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
        window.PageData = { journeys: @json($mapJourneys) };
    </script>
    <script src="{{ asset('views/journey/index.js') }}"></script>
@endpush
