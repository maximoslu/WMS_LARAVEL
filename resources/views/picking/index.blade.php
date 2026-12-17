@extends('layouts.dashboard')

@section('title', 'Preparación guiada')

@section('content')
    <section class="surface-card ops-section-card grid gap-4">
        <h1 class="ops-page-title">Preparación guiada</h1>
        @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
        @if ($errors->any())
            <ul role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        @endif
        <form method="get" action="{{ route('picking.index') }}" class="inline-actions">
            <label for="picking-scope">Cliente y nave</label>
            <select class="auth-input" id="picking-scope" name="scope">
                @foreach ($scopes as $key => [$scopeClient, $scopeWarehouse])
                    <option value="{{ $key }}" @selected($key === $scope)>{{ $scopeClient->name }} · {{ $scopeWarehouse->name }}</option>
                @endforeach
            </select>
            <button type="submit" class="button-secondary">Consultar</button>
        </form>
    </section>

    @if ($client && $warehouse)
        <section class="surface-card ops-section-card grid gap-4">
            <h2 class="ops-page-title">Pedidos pendientes</h2>
            <div class="data-table-wrap">
                <table class="data-table">
                    <thead><tr><th>Pedido</th><th>Líneas</th><th>Operario de {{ $warehouse->name }}</th></tr></thead>
                    <tbody>
                        @forelse ($orders as $order)
                            <tr>
                                <td><strong>{{ $order->referenceCode() }}</strong></td>
                                <td>{{ $order->lines_count }}</td>
                                <td>
                                    @if ($operators->isNotEmpty())
                                        <form method="post" action="{{ route('picking.store') }}" class="inline-actions">
                                            @csrf
                                            <input type="hidden" name="order_id" value="{{ $order->id }}">
                                            <input type="hidden" name="warehouse_id" value="{{ $warehouse->id }}">
                                            <input type="hidden" name="operation_key" value="{{ Str::uuid() }}">
                                            <select class="auth-input" name="operator_id" required aria-label="Operario de {{ $order->referenceCode() }}">
                                                <option value="">Selecciona un operario</option>
                                                @foreach ($operators as $operator)<option value="{{ $operator->id }}">{{ $operator->name }}</option>@endforeach
                                            </select>
                                            <button type="submit" class="button-primary">Asignar preparación</button>
                                        </form>
                                    @else
                                        Ningún operario habilitado para esta nave.
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3">No hay pedidos pendientes de asignar.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $orders->links() }}
        </section>

        <section class="surface-card ops-section-card grid gap-4">
            <h2 class="ops-page-title">Preparaciones y entregas</h2>
            @forelse ($runs as $run)
                @php
                    $planned = $run->lines->sum('planned_units');
                    $picked = $run->lines->sum('picked_units');
                    $missing = collect($run->handoff['pending'] ?? [])->sum();
                    $status = ['pending' => 'Asignada', 'in_progress' => 'En curso', 'paused' => 'Pausada',
                        'incident' => 'En incidencia', 'closed' => 'Cerrada'][$run->task->status] ?? $run->task->status;
                @endphp
                <article class="surface-card compact-card grid gap-3 p-4">
                    <h3 class="font-semibold">{{ $run->order->referenceCode() }} · Tarea {{ $run->task->id }}</h3>
                    <p>{{ $run->task->assignedTo?->name }} · <span class="status-badge">{{ $status }}</span></p>
                    <label class="grid max-w-md gap-1">Unidades preparadas <progress class="w-full" style="accent-color: var(--brand-primary, #00646d)" value="{{ $picked }}" max="{{ max(1, $planned) }}">{{ $picked }} / {{ $planned }}</progress></label>
                    <p><strong>{{ $picked }} de {{ $planned }} unidades</strong>
                        @if ($run->handed_off_at && $picked > 0) · Disponible para packing @endif
                        @if ($missing > 0) · {{ $missing }} pendientes @endif
                    </p>
                    @if ($run->handed_off_at && $picked > 0)
                        <p>Comprobante <code>{{ $run->preparation_uuid }}</code></p>
                        @if ($packingEnabled && $run->task->status === \App\Models\OperationalTask::CLOSED)
                            <form method="post" action="{{ route('picking.pack', $run) }}">
                                @csrf
                                <button type="submit" class="button-secondary">Abrir packing y albarán</button>
                            </form>
                        @endif
                    @endif
                    @if ($missing > 0)
                        <ul>
                            @foreach ($run->lines->filter(fn ($line) => $line->picked_units < $line->planned_units) as $line)
                                <li>{{ $line->plan['sku'] }} · {{ $line->planned_units - $line->picked_units }} uds. · {{ $line->observation['shortage'] ?? '' }}</li>
                            @endforeach
                        </ul>
                        @if ($run->reviewed_at)<p>Revisión registrada · {{ $run->review_note }}</p>@endif
                    @endif
                    @php
                        $action = match (true) {
                            $missing > 0 && ! $run->reviewed_at => 'review',
                            $run->task->status === 'incident' => 'resolve',
                            $run->task->status === 'pending' && ! $run->task->hasActiveAssignment() => 'cancel',
                            default => null,
                        };
                    @endphp
                    @if ($action)
                        <form method="post" action="{{ route('picking.manage', $run) }}" class="inline-actions">
                            @csrf
                            <input type="hidden" name="action" value="{{ $action }}">
                            <input type="hidden" name="operation_key" value="{{ Str::uuid() }}">
                            <input type="hidden" name="version" value="{{ $run->task->version }}">
                            <label>Motivo o decisión <input class="auth-input" name="reason" maxlength="1000" required></label>
                            <button type="submit" class="button-secondary">{{ ['review' => 'Registrar revisión de faltantes',
                                'resolve' => 'Resolver y devolver a pausa', 'cancel' => 'Cancelar preparación sin iniciar'][$action] }}</button>
                        </form>
                    @endif
                </article>
            @empty
                <p>No hay preparaciones en esta nave.</p>
            @endforelse
        </section>
    @endif
@endsection
