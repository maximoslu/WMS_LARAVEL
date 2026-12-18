@extends('layouts.dashboard')

@section('title', 'Excepciones de pedidos')

@section('content')
    <section class="surface-card ops-section-card grid gap-4" aria-labelledby="picking-exceptions">
        <div class="ops-page-headline">
            <h1 class="ops-page-title" id="picking-exceptions">Excepciones de pedidos</h1>
            <a class="button-secondary" href="{{ route('picking.index', ['scope' => $scope]) }}">Preparación guiada</a>
        </div>
        @if ($scopes->isNotEmpty())
            <form method="get" action="{{ route('picking.exceptions.index') }}" class="inline-actions">
                <label for="exceptions-scope">Cliente y nave</label>
                <select class="auth-input" id="exceptions-scope" name="scope">
                    @foreach ($scopes as $key => [$scopeClient, $scopeWarehouse])
                        <option value="{{ $key }}" @selected($key === $scope)>{{ $scopeClient->name }} · {{ $scopeWarehouse->name }}</option>
                    @endforeach
                </select>
                <label for="exceptions-kind">Tipo de excepción</label>
                <select class="auth-input" id="exceptions-kind" name="kind">
                    @foreach ($kinds as $key => $label)
                        <option value="{{ $key }}" @selected($key === $kind)>{{ $label }}</option>
                    @endforeach
                </select>
                <button class="button-primary" type="submit">Consultar</button>
            </form>
        @else
            <p>No tienes ningún ámbito habilitado para preparación guiada.</p>
        @endif
    </section>

    @if ($rows !== null)
        <section class="grid gap-3" aria-label="Excepciones pendientes">
            @forelse ($rows as $row)
                @php
                    $order = $orders->get($row->order_id);
                    $title = match ($row->kind) {
                        'shortage' => 'Faltante por conciliar',
                        'origin' => 'Origen ambiguo',
                        'receipt' => 'Entrada pendiente de vincular',
                        default => $row->physical ? 'Comprobación física pendiente'
                            : ($row->task_status === \App\Models\OperationalTask::PAUSED ? 'Preparación pausada' : 'Preparación en incidencia'),
                    };
                    $next = match ($row->kind) {
                        'shortage' => 'Revisar el faltante en el circuito de recuentos.',
                        'origin' => 'Cotejar la matrícula y su recepción antes de continuar.',
                        'receipt' => 'Consultar las entradas contabilizadas en Cross-docking.',
                        default => $row->physical ? 'Conciliar el paso físico antes de reanudar.' : 'Consultar el estado de la tarea en Preparación guiada.',
                    };
                @endphp
                <article class="surface-card ops-section-card grid gap-2">
                    <div class="ops-page-headline">
                        <h2 class="font-semibold">{{ $title }}</h2>
                        @if ($order)
                            <a class="button-secondary" href="{{ route('merchandise-requests.show', $order) }}">Pedido {{ $order->referenceCode() }}</a>
                        @endif
                    </div>
                    @if ($row->sku || $row->units !== null)
                        <p>{{ $row->sku }} @if ($row->units !== null) · {{ number_format((int) $row->units, 0, ',', '.') }} uds. @endif</p>
                    @endif
                    @if ($row->reason)
                        <p class="break-words">{{ $row->reason }}</p>
                    @endif
                    @if ($row->evidence)
                        <p class="break-words">{{ $row->kind === 'origin' ? 'Matrícula' : 'Referencia de faltante' }} {{ $row->evidence }}</p>
                    @endif
                    <p>{{ $next }}</p>
                    <div class="inline-actions">
                        @if ($row->task_id)
                            <a class="button-secondary" href="{{ route('shift-board.assignment', ['task' => $row->task_id]) }}">Ver tarea {{ $row->task_id }}</a>
                        @endif
                        @if (in_array($row->kind, ['origin', 'receipt'], true))
                            <a class="button-secondary" href="{{ route('picking.index', ['scope' => $scope, 'stage' => 'processes']) }}">Abrir Cross-docking</a>
                        @elseif ($row->kind === 'blocked')
                            <a class="button-secondary" href="{{ route('picking.index', ['scope' => $scope, 'stage' => $row->task_status === \App\Models\OperationalTask::INCIDENT ? 'incident' : 'working']) }}">Abrir preparaciones</a>
                        @elseif ($row->kind === 'shortage')
                            <a class="button-secondary" href="{{ route('stock.inventory.index', ['client_id' => $client->id, 'warehouse_id' => $warehouse->id]) }}">Abrir inventario</a>
                        @endif
                    </div>
                </article>
            @empty
                <p class="surface-card ops-section-card">No hay excepciones pendientes con estos filtros.</p>
            @endforelse
            {{ $rows->links() }}
        </section>
    @endif
@endsection
