{{-- A line's colour square with a train (or bus for BRT) and its type underneath --}}
@props(['line'])

@php
    $fill = '#' . $line->color;
@endphp

<span {{ $attributes->class('line-icon') }} style="background: {{ $fill }}; color: #{{ $line->text_color }}" role="img" aria-label="{{ $line->category }} {{ $line->name }}">
    @if ($line->category === 'BRT')
        <svg viewBox="0 0 24 24" aria-hidden="true">
            <rect x="5" y="2" width="14" height="15" rx="2.5" fill="currentColor" />
            <rect x="7" y="4.5" width="10" height="6" rx="1" fill="{{ $fill }}" />
            <circle cx="8.5" cy="14" r="1.2" fill="{{ $fill }}" />
            <circle cx="15.5" cy="14" r="1.2" fill="{{ $fill }}" />
            <rect x="6.5" y="17" width="3" height="3" rx="1" fill="currentColor" />
            <rect x="14.5" y="17" width="3" height="3" rx="1" fill="currentColor" />
        </svg>
    @else
        <svg viewBox="0 0 24 24" aria-hidden="true">
            <rect x="6" y="2" width="12" height="15" rx="3" fill="currentColor" />
            <rect x="8" y="5" width="8" height="5" rx="1" fill="{{ $fill }}" />
            <circle cx="9.5" cy="13.5" r="1.2" fill="{{ $fill }}" />
            <circle cx="14.5" cy="13.5" r="1.2" fill="{{ $fill }}" />
            <path d="M9 21l1.5-3.5M15 21l-1.5-3.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
        </svg>
    @endif
    <span class="line-icon-mode" aria-hidden="true">{{ $line->category }}</span>
</span>

@once
    @push('css')
        <style>
            .line-icon {
                display: inline-flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
                width: 2.25rem;
                height: 2.25rem;
                border-radius: 0.4rem;
                vertical-align: middle;
            }

            .line-icon svg {
                width: 1.3rem;
                height: 1.3rem;
            }

            .line-icon-mode {
                font-size: 0.5rem;
                font-weight: 700;
                line-height: 1;
            }
        </style>
    @endpush
@endonce
