@extends('layout')

@section('title', __('Plan a journey'))

@push('css')
    <link rel="stylesheet" href="{{ asset('views/journey/index.css') }}" />
@endpush

@php
    $minutes = fn (int $seconds) => trans_choice(':count min|:count mins', (int) ceil($seconds / 60));
@endphp

@section('content')
    <div class="col-lg-8 mx-auto">
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <h1 class="h4 mb-3">{{ __('Plan your MRT, LRT, KTM and ERL journey') }}</h1>

                <form method="GET" action="{{ route('journey.index') }}" x-data="JourneyForm">
                    <div class="form-group">
                        <label for="from" class="font-weight-bold">{{ __('From') }}</label>
                        <x-select2 name="from" :options="$places" :placeholder="__('Choose a station')" :selected="request('from')" @class(['is-invalid' => $errors->has('from')]) required />
                        @error('from')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="text-center mb-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary" x-on:click="swap()">⇅ {{ __('Swap') }}</button>
                    </div>

                    <div class="form-group">
                        <label for="to" class="font-weight-bold">{{ __('To') }}</label>
                        <x-select2 name="to" :options="$places" :placeholder="__('Choose a station')" :selected="request('to')" @class(['is-invalid' => $errors->has('to')]) required />
                        @error('to')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">{{ __('Find route') }}</button>
                </form>
            </div>
        </div>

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
                        <span class="text-muted">{{ __('Arrive around :time', ['time' => $journey['arrive_at']->format('g:i A')]) }}</span>
                    </div>
                    <div class="small text-muted mb-3">
                        {{ $journey['transfers'] ? trans_choice(':count transfer|:count transfers', $journey['transfers']) : __('No transfers') }} ·
                        {{ __('Arrive by :category :line', ['category' => $arrivalLine->category, 'line' => $arrivalLine->name]) }}
                    </div>

                    <ol class="journey-legs list-unstyled mb-0">
                        @foreach ($journey['legs'] as $leg)
                            @if ($leg['type'] === 'ride')
                                <li class="journey-leg" style="--line-color: #{{ $leg['line']->color }}">
                                    <span class="badge" style="background: #{{ $leg['line']->color }}; color: #{{ $leg['line']->text_color }}">{{ $leg['line']->category }} {{ $leg['line']->name }}</span>
                                    <div class="font-weight-bold mt-1">{{ $leg['from']->name }} → {{ $leg['to']->name }}</div>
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

        @if ($searched && !$journeys)
            <div class="alert alert-warning">{{ __('No route found between these stations.') }}</div>
        @endif
    </div>
@endsection

@push('js')
    <script src="{{ asset('views/journey/index.js') }}"></script>
@endpush
