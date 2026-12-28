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
            <input type="hidden" name="stage" value="{{ $stage }}">
            <button type="submit" class="button-secondary">Consultar</button>
        </form>
    </section>

    @if ($client && $warehouse)
        @if ($historyOrder === null)
        <section class="surface-card ops-section-card grid gap-3" aria-labelledby="picking-workload">
            <div class="ops-page-headline">
                <h2 class="font-semibold" id="picking-workload">Carga de trabajo · {{ $warehouse->name }}</h2>
                <a class="{{ $riskCount > 0 ? 'status-badge status-badge--warning' : 'status-badge' }}"
                   href="{{ route('picking.index', ['scope' => $scope, 'stage' => 'risk']) }}">{{ $riskCount }} en riesgo</a>
            </div>
            <div class="flex flex-wrap gap-2" aria-label="Cola por operario">
                @foreach ($operators as $worker)
                    @php
                        $load = $workload->get($worker->id, ['tasks' => 0, 'units' => 0, 'at_risk' => 0]);
                    @endphp
                    <a class="surface-card p-3" href="{{ route('picking.index', ['scope' => $scope, 'stage' => 'working', 'operator' => $worker->id]) }}"
                       @if ($operatorFilter === $worker->id) aria-current="true" @endif>
                        <strong>{{ $worker->name }}</strong>
                        <span class="block">{{ $load['tasks'] }} {{ $load['tasks'] === 1 ? 'tarea' : 'tareas' }} · {{ $load['units'] }} uds. por comprobar</span>
                        @if ($load['at_risk'])<span class="block">{{ $load['at_risk'] }} en riesgo</span>@endif
                    </a>
                @endforeach
                @if (isset($workload[0]))
                    <div class="surface-card p-3"><strong>Sin asignar</strong>
                        <span class="block">{{ $workload[0]['tasks'] }} {{ $workload[0]['tasks'] === 1 ? 'tarea' : 'tareas' }} · {{ $workload[0]['units'] }} uds. por comprobar</span>
                    </div>
                @endif
            </div>
        </section>
        @endif
        <nav class="inline-actions" aria-label="Estados de preparación">
            @foreach ($stages as $key => $stageLabel)
                <a class="{{ $key === $stage ? 'button-primary' : 'button-secondary' }}"
                   href="{{ route('picking.index', ['scope' => $scope, 'stage' => $key]) }}"
                   @if ($key === $stage) aria-current="page" @endif>{{ $stageLabel }}</a>
            @endforeach
            <a class="button-secondary" href="{{ route('picking.exceptions.index', ['scope' => $scope]) }}">Excepciones</a>
        </nav>

        @if ($stage === 'waves')
            @include('picking.waves')
        @elseif ($stage === 'replenishment')
            @include('picking.replenishment')
        @elseif ($stage === 'processes')
            @include('picking.processes')
        @endif

        @if ($historyOrder === null && $operatorFilter === null && in_array($stage, ['all', 'pending', 'risk'], true))
        <section class="surface-card ops-section-card grid gap-4">
            <h2 class="ops-page-title">Pedidos pendientes</h2>
            <div class="data-table-wrap ops-table-scroll">
                <table class="data-table" aria-label="Pedidos pendientes de asignar">
                    <thead><tr><th>Pedido</th><th>Fecha solicitada</th><th>Prioridad</th><th class="wms-table-number">Líneas</th><th>Operario de {{ $warehouse->name }}</th></tr></thead>
                    <tbody>
                        @forelse ($orders as $order)
                            <tr>
                                <td><strong>{{ $order->referenceCode() }}</strong></td>
                                <td>{{ $order->requested_date?->format('d/m/Y') ?? 'Sin fecha' }}
                                    @if ($order->requested_date?->lt(today()))
                                        <span class="status-badge status-badge--warning">Vencido</span>
                                    @elseif ($order->requested_date?->isToday())
                                        <span class="status-badge status-badge--warning">Vence hoy</span>
                                    @endif
                                </td>
                                <td>{{ \App\Services\Stock\GuidedPicking::priority($order) === 'urgent' ? 'Urgente' : 'Normal' }}</td>
                                <td class="wms-table-number">{{ $order->lines_count }}</td>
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
                            <tr><td colspan="5">No hay pedidos pendientes de asignar.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $orders->links() }}
        </section>
        @endif

        @if (! in_array($stage, ['pending', 'waves', 'replenishment', 'processes'], true))
        <section class="surface-card ops-section-card grid gap-4">
            <h2 class="ops-page-title">{{ $historyOrder === null ? 'Preparaciones y entregas' : 'Tandas del pedido' }}</h2>
            @if ($operatorFilter !== null)
                <p>Cola de {{ $operators->firstWhere('id', $operatorFilter)->name }} ·
                    <a href="{{ route('picking.index', ['scope' => $scope, 'stage' => 'working']) }}">Ver todos los operarios</a>
                </p>
            @endif
            @php
                $lastGroup = null;
            @endphp
            @forelse ($runs as $run)
                @php
                    $planned = $run->lines->sum('planned_units');
                    $picked = $run->lines->sum('picked_units');
                    $missing = collect($run->handoff['pending'] ?? [])->sum();
                    $group = [$run->task->priority, $run->picking_zone, $run->picking_location !== null];
                    $status = ['pending' => 'Asignada', 'in_progress' => 'En curso', 'paused' => 'Pausada',
                        'incident' => 'En incidencia', 'closed' => 'Cerrada'][$run->task->status] ?? $run->task->status;
                @endphp
                @if ($historyOrder === null && $lastGroup !== $group)
                    <p class="font-semibold">
                        {{ $warehouse->name }} · {{ $run->picking_zone ?: ($run->picking_location ? 'Sin zona' : 'Sin siguiente ubicación') }}
                        @if ($run->task->priority === 1) · Urgente @endif
                    </p>
                    @php
                        $lastGroup = $group;
                    @endphp
                @endif
                <article class="surface-card compact-card grid gap-3 p-4">
                    <h3 class="font-semibold">{{ $run->order->referenceCode() }} · Tarea {{ $run->task->id }}</h3>
                    <p>{{ $run->task->assignedTo?->name }} · <span class="status-badge">{{ $status }}</span>
                        @if ($run->task->priority === 1) · Urgente @endif
                        @if ($run->order->requested_date) · {{ $run->order->requested_date->format('d/m/Y') }} @endif
                    </p>
                    @if ($run->picking_location)
                        <p>Siguiente ubicación · <strong>{{ $run->picking_location }}</strong></p>
                    @endif
                    @if (($run->handed_off_at === null || $missing > 0) && $run->order->requested_date?->lte(today()))
                        <p><span class="status-badge status-badge--warning">{{ $run->order->requested_date->isToday() ? 'Vence hoy' : 'Vencido' }}</span></p>
                    @endif
                    @if ($run->previous)
                        <p>Tanda anterior <code>{{ $run->previous->preparation_uuid }}</code>
                            · {{ array_sum($run->previous->handoff['quantities'] ?? []) }} unidades preparadas</p>
                        @if ($packingEnabled && array_sum($run->previous->handoff['quantities'] ?? []) > 0)
                            <form method="post" action="{{ route('picking.pack', $run->previous) }}">
                                @csrf
                                <button type="submit" class="button-secondary">Abrir packing de la tanda anterior</button>
                            </form>
                        @endif
                        @if ($historyOrder === null)
                            <p><a class="button-secondary" href="{{ route('picking.index', ['scope' => $scope, 'order' => $run->order->id]) }}">Ver tandas del pedido</a></p>
                        @endif
                    @endif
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
                                <button type="submit" class="button-secondary">Abrir packing</button>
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
                    @if ($missing > 0 && $historyOrder === null)
                        <div>
                            <a class="button-secondary" href="{{ route('picking.index', ['scope' => $scope, 'stage' => 'incident', 'proposal' => $run->id]) }}">
                                Proponer partidas alternativas
                            </a>
                        </div>
                        @if ($alternativeRun?->is($run))
                            <div class="grid gap-2">
                                <h4 class="font-semibold">Propuesta por orden de rotación</h4>
                                <ul>
                                    @forelse ($proposal as $option)
                                        <li>{{ $option['sku'] }} · {{ $option['lot'] }} · {{ $option['location'] }} · {{ $option['units'] }} uds. · {{ $option['rotation'] }}</li>
                                    @empty
                                        <li>No hay partidas nuevas elegibles. Todavía pueden reutilizarse reservas aptas del pedido.</li>
                                    @endforelse
                                </ul>
                                <form method="post" action="{{ route('picking.manage', $run) }}" class="inline-actions">
                                    @csrf
                                    <input type="hidden" name="action" value="continue">
                                    <input type="hidden" name="version" value="{{ $run->task->version }}">
                                    <input type="hidden" name="operation_key" value="{{ Str::uuid() }}">
                                    <select class="auth-input" name="operator_id" required aria-label="Operario de continuación">
                                        <option value="">Selecciona un operario</option>
                                        @foreach ($operators as $operator)<option value="{{ $operator->id }}">{{ $operator->name }}</option>@endforeach
                                    </select>
                                    <button type="submit" class="button-primary">Asignar saldo pendiente</button>
                                </form>
                            </div>
                        @endif
                    @endif
                    @if ($historyOrder === null && ! $run->physical_uncertain && $run->task->assignedTo && (in_array($run->task->status, ['pending', 'paused'], true)
                        || ($run->task->status === 'in_progress' && $run->task->assignment_id && ! $run->task->hasActiveAssignment())))
                        <form method="post" action="{{ route('picking.manage', $run) }}" class="inline-actions">
                            @csrf
                            <input type="hidden" name="action" value="reassign">
                            <input type="hidden" name="version" value="{{ $run->task->version }}">
                            <input type="hidden" name="operation_key" value="{{ Str::uuid() }}">
                            <label>Reasignar a
                                <select class="auth-input" name="operator_id" required>
                                    <option value="">Selecciona un operario</option>
                                    @foreach ($operators->where('id', '!=', $run->task->assignee_id) as $operator)
                                        <option value="{{ $operator->id }}">{{ $operator->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label>Motivo del cambio <input class="auth-input" name="reason" maxlength="1000" required></label>
                            <button type="submit" class="button-secondary">Reasignar preparación</button>
                        </form>
                    @elseif ($run->physical_uncertain)
                        <p>La instrucción física sigue abierta. Comprueba el resultado antes de cambiar de operario.</p>
                    @endif
                    @php
                        $action = match (true) {
                            $missing > 0 && ! $run->reviewed_at => 'review',
                            $run->task->status === 'incident' => 'resolve',
                            $run->task->status === 'pending' && ! $run->task->hasActiveAssignment() => 'cancel',
                            default => null,
                        };
                    @endphp
                    @if ($action && $historyOrder === null)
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
            {{ $runs->links() }}
        </section>
        @endif
    @endif
@endsection
