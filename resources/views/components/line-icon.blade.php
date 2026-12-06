{{-- A line's colour square with a train (or bus for BRT) and its type underneath; size "sm" for fields and route cards --}}
@props(['line', 'size' => null])

@php
    $fill = '#' . $line->color;
    // White text unless the colour is too light to read it on (contrast under 3:1), e.g. Putrajaya yellow and Monorail lime
    [$r, $g, $b] = array_map(fn ($hex) => (($c = hexdec($hex) / 255) <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4), str_split($line->color, 2));
    $ink = (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) > 0.3 ? '#0F172A' : '#' . $line->text_color;
@endphp

<span {{ $attributes->class(['line-icon', 'line-icon-sm' => $size === 'sm']) }} style="background: {{ $fill }}; color: {{ $ink }}" role="img" aria-label="{{ $line->category }} {{ $line->name }}">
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
                gap: 1px;
                flex-shrink: 0;
                width: 40px;
                height: 40px;
                border-radius: 8px;
                vertical-align: middle;
            }

            .line-icon svg {
                width: 22px;
                height: 22px;
            }

            .line-icon-mode {
                font: 800 8px/1 Inter, sans-serif;
                letter-spacing: 0.04em;
            }

            .line-icon-sm {
                width: 32px;
                height: 32px;
                border-radius: 6px;
            }

            .line-icon-sm svg {
                width: 18px;
                height: 18px;
            }

            .line-icon-sm .line-icon-mode {
                font-size: 7px;
            }

            @media (max-width: 991.98px) {
                .line-icon {
                    width: 36px;
                    height: 36px;
                }

                .line-icon svg {
                    width: 20px;
                    height: 20px;
                }

                .line-icon-sm {
                    width: 28px;
                    height: 28px;
                }

                .line-icon-sm svg {
                    width: 16px;
                    height: 16px;
                }
            }
        </style>
    @endpush
@endonce
