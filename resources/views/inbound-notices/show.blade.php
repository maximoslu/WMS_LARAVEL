@extends('layouts.dashboard')

@section('title', $notice->referenceCode().' | MAXIMO WMS')
@section('topbar_title', 'Aviso de entrada')

@section('content')
    <x-breadcrumbs :items="[['label' => 'Avisos de entrada', 'href' => route('inbound-notices.index')], ['label' => $notice->referenceCode()]]" />
    <div class="wms-list-page">
        <section class="surface-card compact-card wms-list-header">
            <div class="wms-list-heading">
                <h2 class="ops-page-title page-title-compact">{{ $notice->referenceCode() }}</h2>
                <p>{{ $notice->client->name }} · {{ $notice->warehouse->code }} · {{ $notice->warehouse->name }}</p>
            </div>
            @if ($receipts->total() === 0)
                <a class="button-secondary compact-button" href="{{ route('inbound-notices.edit', $notice) }}">Editar aviso</a>
            @endif
        </section>
        @if (session('status'))
            <p class="surface-card compact-card p-4 sm:p-5" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <ul class="surface-card compact-card p-4 sm:p-5" role="alert">
                @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        @endif
        <section class="surface-card compact-card p-4 sm:p-5">
            <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div><dt>Fecha prevista</dt><dd>{{ $notice->expected_on?->format('d/m/Y') ?? 'Sin fecha' }}</dd></div>
                <div><dt>Proveedor</dt><dd>{{ $notice->supplier?->name ?? 'Sin proveedor' }}</dd></div>
                <div><dt>Booking</dt><dd>
                    @if ($notice->booking)
                        <a class="table-link" href="{{ route('bookings.show', $notice->booking) }}">{{ $notice->booking->referenceCode() }}</a>
                    @else
                        Sin booking
                    @endif
                </dd></div>
                @if ($notice->external_id)
                    <div><dt>Referencia externa</dt><dd>{{ $notice->external_source }} · {{ $notice->external_id }}</dd></div>
                @endif
            </dl>
            @if ($notice->notes)<p class="mt-3">{{ $notice->notes }}</p>@endif
        </section>

        <section class="surface-card compact-card p-4 sm:p-5">
            <h3 class="text-base font-semibold">Recibido contra esperado</h3>
            <p>Recibido incluye todas las unidades del albarán. Admitido descuenta las unidades todavía retenidas.</p>
            <div class="overflow-x-auto mt-3">
                <table class="data-table w-full">
                    <thead><tr><th>Artículo</th><th>Esperado</th><th>Recibido</th><th>Pendiente</th><th>Exceso</th><th>Admitido</th><th>Retenido</th><th>Daño por contabilizar</th></tr></thead>
                    <tbody>
                        @foreach ($summary as $line)
                            @php($item = $items->get($line['item_id']))
                            <tr>
                                <th scope="row">{{ $item?->sku ?? '#'.$line['item_id'] }} · {{ $item?->description }}</th>
                                @foreach (['expected_units', 'received_units', 'pending_units', 'excess_units', 'admitted_units', 'retained_units', 'pending_retention_units'] as $quantity)
                                    <td class="{{ $quantity === 'excess_units' && $line[$quantity] > 0 ? 'font-bold text-amber-900' : '' }}">{{ number_format($line[$quantity], 0, ',', '.') }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="surface-card compact-card p-4 sm:p-5">
            <h3 class="text-base font-semibold">Albaranes vinculados</h3>
            <div class="overflow-x-auto">
                <table class="data-table w-full">
                    <thead><tr><th>Albarán</th><th>Referencia externa</th><th>Estado</th><th>Documento</th></tr></thead>
                    <tbody>
                        @forelse ($receipts as $receipt)
                            <tr>
                                <td><a class="table-link" href="{{ route('goods-receipts.show', $receipt) }}">{{ $receipt->receipt_number ?: 'Entrada #'.$receipt->id }}</a></td>
                                <td>{{ $receipt->external_document_number ?? '—' }}</td>
                                <td>{{ $receipt->statusLabel() }}</td>
                                <td>@if ($receipt->document_path)<a class="table-link" href="{{ route('goods-receipts.document', $receipt) }}">Ver documento</a>@else — @endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="4">Todavía no hay albaranes vinculados.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $receipts->links() }}
            <div class="mt-4 grid gap-3 lg:grid-cols-2">
                <form method="GET" action="{{ route('inbound-notices.show', $notice) }}" class="flex flex-wrap items-end gap-3">
                    <label class="auth-field"><span>Buscar albarán pendiente</span>
                        <input class="auth-input" type="search" name="albaran" value="{{ $search }}" maxlength="100">
                    </label>
                    <button class="button-secondary compact-button" type="submit">Buscar</button>
                </form>
                <form method="POST" action="{{ route('inbound-notices.link', $notice) }}" class="flex flex-wrap items-end gap-3">
                    @csrf
                    <label class="auth-field"><span>Albarán</span>
                        <select class="auth-input" name="goods_receipt_id" required>
                            <option value="">Selecciona un albarán</option>
                            @foreach ($candidates as $candidate)
                                <option value="{{ $candidate->id }}">{{ $candidate->receipt_number ?: 'Entrada #'.$candidate->id }} · {{ $candidate->external_document_number }} · {{ $candidate->received_at?->format('d/m/Y') }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="button-primary compact-button" type="submit" @disabled($candidates->isEmpty())>Vincular y registrar llegada</button>
                </form>
            </div>
        </section>

        <section class="surface-card compact-card p-4 sm:p-5">
            <h3 class="text-base font-semibold">Historial</h3>
            <ul class="space-y-2">
                @foreach ($history as $event)
                    <li>
                        <time datetime="{{ $event->occurred_at?->toAtomString() }}">{{ $event->occurred_at?->format('d/m/Y H:i') }}</time> · {{ $event->user_name }} · {{ $event->description }}
                        @if ($event->new_values['reason'] ?? null)<p>{{ $event->new_values['reason'] }}</p>@endif
                        @if ($event->event === 'inbound_notice_updated')
                            <details>
                                <summary>Ver cambios</summary>
                                <dl>
                                    <dt>Anterior</dt><dd><pre class="whitespace-pre-wrap">{{ json_encode($event->old_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></dd>
                                    <dt>Actual</dt><dd><pre class="whitespace-pre-wrap">{{ json_encode($event->new_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></dd>
                                </dl>
                            </details>
                        @endif
                    </li>
                @endforeach
            </ul>
            {{ $history->links() }}
        </section>
    </div>
@endsection
