@props(['numbers'])

@if ($numbers)
    <details>
        <summary>Números de serie ({{ count($numbers) }})</summary>
        <ul>@foreach ($numbers as $number)<li>{{ $number }}</li>@endforeach</ul>
    </details>
@endif
