{{-- Same API as onpay-next's <x-select2>: options are value => label --}}
@props([
    'name' => null,
    'options' => [],
    'placeholder' => null,
    'selected' => null,
    'clearable' => false,
])

<select
    name="{{ $name }}"
    {{ $attributes->merge(['id' => $name, 'style' => 'width: 100%']) }}
    x-data
    x-init="const classes = [...$el.classList]; $($el).select2({ theme: 'bootstrap4', placeholder: @js($placeholder), allowClear: @js($clearable) }); $el.nextElementSibling.classList.add(...classes)"
>
    @if ($placeholder)
        <option value=""></option>
    @endif
    @foreach ($options as $value => $label)
        <option value="{{ $value }}" @selected((string) $selected === (string) $value)>{{ $label }}</option>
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
    @endpush
@endonce
