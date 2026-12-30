@php
    $maximum = $reading['max'];
    $occupied = $reading['occupied'];
    $percent = $reading['percent'];
    $identified = $reading['identified'];
    $formatNumber = static fn (int $number): string => number_format($number, 0, ',', '.');
    $tone = match (true) {
        $maximum === null, $percent === null, $occupied === 0 => 'neutral',
        $occupied >= $maximum => 'full',
        $percent >= 95 => 'near',
        $percent >= 80 => 'high',
        default => 'open',
    };
    $headline = match (true) {
        $occupied === null && $identified > 0 => $formatNumber($identified) . ($identified === 1 ? ' palé identificado' : ' palés identificados'),
        $occupied === null => 'Ocupación sin determinar',
        $maximum === null => $formatNumber($occupied) . ($occupied === 1 ? ' palé' : ' palés'),
        default => $formatNumber($occupied) . '/' . $formatNumber($maximum) . ' palés',
    };
    $detail = match (true) {
        $maximum === null && $occupied === null && $identified > 0 => 'Ocupación parcial · Capacidad sin definir',
        $maximum === null => 'Capacidad sin definir',
        $occupied === null => 'Ocupación sin determinar · Máx. ' . $formatNumber($maximum),
        $occupied > $maximum => 'Sobreocupada',
        $occupied === $maximum => 'Completa',
        $occupied === 0 && $reading['committed'] === 0 => 'Vacía',
        $reading['available'] === 0 => 'Sin plazas libres',
        $reading['available'] !== null => $formatNumber($reading['available']) . ($reading['available'] === 1 ? ' plaza libre' : ' plazas libres'),
        default => 'Disponibilidad sin determinar',
    };
    $commitment = match (true) {
        $reading['committed'] === null => 'Plazas comprometidas sin determinar',
        $reading['committed'] > 0 => $formatNumber($reading['committed']) . ' plazas comprometidas',
        default => null,
    };
@endphp
<div class="location-capacity location-capacity--{{ $tone }}">
    <div class="location-capacity-line">
        <strong class="location-text" title="{{ $headline }}">{{ $headline }}</strong>
        @if ($percent !== null)
            <span class="location-capacity-percent">{{ $formatNumber($percent) }} %</span>
        @endif
    </div>
    @if ($percent !== null && $maximum !== null)
        <progress class="location-capacity-bar" value="{{ min(100, $percent) }}" max="100" aria-label="Ocupación física de {{ $code }}"></progress>
    @else
        <span class="location-capacity-bar" aria-hidden="true"></span>
    @endif
    <small class="location-text location-capacity-detail" title="{{ $detail }}{{ $commitment ? ' · ' . $commitment : '' }}">
        {{ $detail }}@if ($commitment)<span class="location-commitment"> · {{ $commitment }}</span>@endif
    </small>
</div>
