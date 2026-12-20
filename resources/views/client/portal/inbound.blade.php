@extends('layouts.dashboard')

@section('title', 'Avisos de entrada | MAXIMO WMS')
@section('topbar_title', 'Avisos de entrada')

@section('content')
    <div class="client-portal">
        <a class="portal-row-action" href="{{ route('dashboard') }}">← Portal del cliente</a>
        <section class="portal-panel">
            <h1>Avisos de entrada</h1>
            <p>Consulta el detalle de tus avisos y registra artículos y cantidades para una cita aprobada.</p>
            @if ($showEntryGuidance)
                <p>Si necesitas enviar mercancía de vuelta, solicita una cita de entrada. Cuando se apruebe, registra los artículos y cantidades en un aviso. Almacén confirmará la recepción.</p>
            @endif
            <a class="portal-button" href="{{ route('client-portal.inbound.create') }}">Nuevo aviso de entrada</a>
            <a class="portal-button" href="{{ route('bookings.create') }}">Solicitar cita de entrada</a>
        </section>
        @if (session('status'))
            <p class="alert alert-success" role="status">{{ session('status') }}</p>
        @endif
        <section class="portal-panel" aria-labelledby="portal-notices-list">
            <header class="portal-panel-head"><h2 id="portal-notices-list">Avisos registrados</h2></header>
            <ul class="portal-list">
                @forelse ($notices as $notice)
                    <li>
                        <span class="portal-list-title">
                            <strong>{{ $notice->referenceCode() }}</strong>
                            @if ($notice->lines->isNotEmpty())
                                <details>
                                    <summary>Artículos y cantidades</summary>
                                    @foreach ($notice->lines as $line)
                                        @if ($line->item)
                                            <small class="block">{{ $line->item->sku }} · {{ number_format($line->expected_units, 0, ',', '.') }} ud.</small>
                                        @endif
                                    @endforeach
                                </details>
                            @endif
                            <small>{{ $notice->expected_on?->format('d/m/Y') ?? 'Sin fecha prevista' }} · {{ number_format($notice->lines_sum_expected_units ?? 0, 0, ',', '.') }} unidades previstas</small>
                            @foreach ($notice->receipts as $receipt)
                                <a class="portal-row-action" href="{{ route('client-goods-receipts.download', $receipt) }}">Descargar albarán {{ $receipt->receipt_number ?: '#'.$receipt->id }}</a>
                            @endforeach
                        </span>
                        <span class="portal-status">{{ $notice->recorded_receipts_count === 0 ? 'Sin llegadas registradas' : ($notice->recorded_receipts_count === 1 ? '1 llegada registrada' : $notice->recorded_receipts_count.' llegadas registradas') }}</span>
                    </li>
                @empty
                    <li class="portal-empty">Aún no tienes avisos previos registrados.</li>
                @endforelse
            </ul>
            {{ $notices->links() }}
        </section>
    </div>
@endsection
