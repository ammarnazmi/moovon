{{-- Like onpay-next's <x-select2> (options are value => label), plus keywords: value => extra words to search by, and selectionLabels: value => shorter text shown once picked --}}
@props([
    'name' => null,
    'options' => [],
    'keywords' => [],
    'selectionLabels' => [],
    'placeholder' => null,
    'selected' => null,
    'clearable' => false,
])

<select
    name="{{ $name }}"
    {{ $attributes->merge(['id' => $name, 'style' => 'width: 100%']) }}
    x-data
    x-init="const classes = [...$el.classList]; $($el).select2({ theme: 'bootstrap4', matcher: select2WordMatcher, sorter: select2LabelMatchesOnly, templateSelection: (data) => data.element?.dataset.selection || data.text, placeholder: @js($placeholder), allowClear: @js($clearable), dropdownAutoWidth: true }); $el.nextElementSibling.classList.add(...classes)"
>
    @if ($placeholder)
        {{-- Shown only until select2 loads; select2 leaves the placeholder option out of its list --}}
        <option value="">{{ $placeholder }}</option>
    @endif
    @foreach ($options as $value => $label)
        <option value="{{ $value }}" @if (isset($keywords[$value])) data-keywords="{{ $keywords[$value] }}" @endif @if (isset($selectionLabels[$value])) data-selection="{{ $selectionLabels[$value] }}" @endif @selected((string) $selected === (string) $value)>{{ $label }}</option>
    @endforeach
    {{ $slot }}
</select>

@once
    @push('css')
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/css/select2.min.css" integrity="sha384-KZO2FRYNmIHerhfYMjCIUaJeGBRXP7CN24SiNSG+wdDzgwvxWbl16wMVtWiJTcMt" crossorigin="anonymous" />
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/apih/select2-bootstrap4@1.0.0/dist/style.min.css" integrity="sha384-MAxMidUTkxxTbERRV0ZSALQxbH6qA+Xck3TD9Me8QsjnWur2mfN1hWkosG7/030t" crossorigin="anonymous" />
    @endpush

    @push('js')
        <script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.slim.min.js" integrity="sha384-5AkRS45j4ukf+JbWAfHL8P4onPA9p0KwwP7pUdjSQA3ss9edbJUJc/XcYAiheSSz" crossorigin="anonymous"></script>
        <script src="https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/js/select2.min.js" integrity="sha384-JnbsSLBmv2/R0fUmF2XYIcAEMPHEAO51Gitn9IjL4l89uFTIgtLF1+jqIqqd9FSk" crossorigin="anonymous"></script>
        <script>
            // Every typed word must appear somewhere in the label or the option's data-keywords, in any order
            function select2WordMatcher(params, data) {
                const words = (params.term || '').toLowerCase().split(/\s+/).filter(Boolean);
                const text = `${data.text} ${data.element?.dataset.keywords || ''}`.toLowerCase();
                // Read by the sorter, which select2 doesn't give the search term
                data.labelMatch = words.every((word) => data.text.toLowerCase().includes(word));

                return words.every((word) => text.includes(word)) ? data : null;
            }

            // Options found only by their keywords show only when no option's own label matches
            function select2LabelMatchesOnly(results) {
                const labelMatches = results.filter((result) => result.labelMatch);

                return labelMatches.length ? labelMatches : results;
            }
        </script>
    @endpush
@endonce
