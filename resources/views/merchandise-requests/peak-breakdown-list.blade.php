<ul class="order-peak-breakdown-list">
    @foreach ($peaks as $peak)
        <li><strong>{{ $peak['sku'] }}</strong> · {{ $peak['description'] }}<br>{{ $peak['detail'] }}</li>
    @endforeach
</ul>
