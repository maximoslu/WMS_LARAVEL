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
            <form method="GET" action="{{ route('client-portal.inbound.index') }}" class="portal-form portal-arrival-filter">
                <label for="portal-arrival-state">Estado de las llegadas
                    <select id="portal-arrival-state" name="arrival" class="auth-input">
                        @foreach ($arrivalFilters as $value => $label)
                            <option value="{{ $value }}" @selected($arrival === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="portal-form-actions">
                    <button type="submit" class="portal-button">Filtrar avisos</button>
                    @if ($arrival !== '')
                        <a class="portal-row-action" href="{{ route('client-portal.inbound.index') }}">Limpiar filtro</a>
                    @endif
                </div>
            </form>
            <ul class="portal-list">
                @forelse ($notices as $notice)
                    <li class="portal-notice-row">
                        <div class="portal-list-title">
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
                        </div>
                        @php($arrivals = $notice->receipts->count())
                        <span class="portal-status">{{ $arrivals === 0 ? 'Sin llegadas registradas' : ($arrivals === 1 ? '1 llegada registrada' : $arrivals.' llegadas registradas') }}</span>
                        @if ($arrivals > 0)
                            <ul class="portal-notice-arrivals" aria-label="Llegadas del aviso {{ $notice->referenceCode() }}">
                                @foreach ($notice->receipts as $receipt)
                                    <li>
                                        <strong>{{ $receipt->isConfirmed() ? 'Confirmada' : 'En revisión' }}</strong>
                                        <small>{{ $receipt->received_at?->format('d/m/Y') ?? 'Sin fecha de recepción' }} · {{ $receipt->recorded_units === null ? 'Sin cantidades registradas' : number_format($receipt->recorded_units, 0, ',', '.').' unidades registradas' }}</small>
                                        @if ($receipt->has_document)
                                            <a class="portal-row-action" href="{{ route('client-goods-receipts.download', $receipt) }}">Descargar albarán {{ $receipt->receipt_number ?: '#'.$receipt->id }}</a>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @empty
                    <li class="portal-empty">{{ $arrival === '' ? 'Aún no tienes avisos previos registrados.' : 'Ningún aviso coincide con el filtro.' }}</li>
                @endforelse
            </ul>
            {{ $notices->links() }}
        </section>
    </div>
@endsection
