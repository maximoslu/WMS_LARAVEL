@props(['dates'])

@foreach (\App\Support\Stock\ShelfLife::labels($dates) as $label => $value)
    <div>{{ $label }} · {{ $value }}</div>
@endforeach
