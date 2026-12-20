@extends('layouts.dashboard')

@section('title', 'DEV-'.$case->id.' | MAXIMO WMS')
@section('topbar_title', 'DEVOLUCIONES')

@section('content')
    <x-breadcrumbs :items="[['label' => 'Devoluciones', 'href' => route('returns.index')], ['label' => 'DEV-'.$case->id]]" />
    <div class="wms-list-page">
        @if (session('status')) <p class="alert alert-success" role="status">{{ session('status') }}</p> @endif
        @if ($errors->any()) <p class="alert alert-error" role="alert">{{ $errors->first() }}</p> @endif
        @php($open = ! in_array($case->state, ['closed', 'declined'], true))
        <section class="surface-card wms-list-header">
            <div class="wms-list-heading">
                <span class="wms-list-kicker">{{ \App\Models\ReturnCase::STATES[$case->state] }} · {{ $case->kind === 'announced' ? 'Avisada' : 'Sin aviso' }}</span>
                <div class="wms-list-title-row"><h2>DEV-{{ $case->id }} · {{ $case->client?->name ?? 'Propietario por identificar' }}</h2></div>
                <p>{{ $case->warehouse->name }} · {{ $case->reason }} @if($case->external_reference) · {{ $case->external_reference }} @endif</p>
                <p class="wms-list-subtitle">
                    @if ($case->dispatch)
                        Expedición <a href="{{ route('dispatches.delivery-note', $case->dispatch) }}" class="underline">{{ $case->dispatch->dispatchNumber() }}</a>
                        @if ($case->dispatch->merchandiseRequest) · Pedido {{ $case->dispatch->merchandiseRequest->referenceCode() }} @endif
                    @else
                        Expedición pendiente de identificar
                    @endif
                    @if ($case->arrived_at) · Llegada {{ $case->arrived_at->format('d/m/Y H:i') }} @endif
                    @if ($case->authorized_at) · Autorizada para inspección y decisión @endif
                </p>
            </div>
            <a class="button-secondary" href="{{ route('returns.quality') }}">Panel de inspecciones</a>
        </section>

        @if ($open)
            <section class="surface-card p-4">
                <h3 class="text-lg font-semibold">Solicitud y llegada</h3>
                <div class="grid gap-4 mt-3">
                    @if ($manager && ! $case->dispatch)
                        <form class="flex flex-wrap items-end gap-3" method="post" action="{{ route('returns.act', [$case, 'identify']) }}">
                            @csrf @include('returns.key')
                            <label class="auth-field"><span>ID del cliente</span><input class="auth-input" type="number" min="1" name="client_id" value="{{ $case->client_id }}" required></label>
                            <label class="auth-field"><span>ID de la expedición</span><input class="auth-input" type="number" min="1" name="dispatch_id" required></label>
                            @include('returns.reason')
                            <button class="button-primary">Identificar propietario y expedición</button>
                        </form>
                    @endif
                    @if ($manager && $case->dispatch && ! $case->authorized_at)
                        <form class="flex flex-wrap items-end gap-3" method="post" action="{{ route('returns.act', [$case, 'authorize']) }}">
                            @csrf @include('returns.key') @include('returns.reason')
                            @unless ($case->requires_client_decision)
                                <label class="flex gap-2 items-center"><input type="checkbox" name="requires_client_decision" value="1"><span>Exigir conformidad del cliente</span></label>
                            @endunless
                            <button class="button-primary">Autorizar devolución</button>
                            @unless ($case->arrived_at)
                                <button class="button-secondary" formaction="{{ route('returns.act', [$case, 'decline']) }}">Denegar</button>
                            @endunless
                        </form>
                    @endif
                    @unless ($case->arrived_at)
                        <form class="flex flex-wrap items-end gap-3" method="post" action="{{ route('returns.act', [$case, 'arrive']) }}">
                            @csrf @include('returns.key') @include('returns.reason', ['reasonLabel' => 'Parte de llegada'])
                            <button class="button-primary">Registrar llegada</button>
                        </form>
                    @endunless
                    <form class="flex flex-wrap items-end gap-3" method="post" action="{{ route('returns.act', [$case, 'add_line']) }}">
                        @csrf @include('returns.key')
                        @include('returns.original')
                        <label class="auth-field"><span>Descripción si no se identifica</span><input class="auth-input" name="description" maxlength="255"></label>
                        <label class="auth-field"><span>Unidades esperadas</span><input class="auth-input" type="number" min="0" name="expected" value="{{ $case->kind === 'unannounced' ? '0' : '' }}" required></label>
                        <button class="button-secondary">Añadir línea</button>
                    </form>
                </div>
            </section>
        @endif

        <section class="surface-card p-4">
            <h3 class="text-lg font-semibold">Contenido e inspección</h3>
            <div class="data-table-wrap mt-3">
                <table class="data-table table-compact">
                    <thead><tr><th>Partida o descripción</th><th>Esperadas</th><th>Recibidas</th><th>Diferencia</th><th>Estado</th><th>Clasificación</th></tr></thead>
                    <tbody>
                        @forelse ($case->lines as $line)
                            @php($delta = $line->received_units === null ? null : $line->received_units - $line->expected_units)
                            <tr>
                                <td><strong>{{ $line->description }}</strong>
                                    @if ($line->inventory_movement_id) <small class="block">Origen · mov. #{{ $line->inventory_movement_id }}</small> @endif
                                    @if ($line->receipt) <a class="underline block" href="{{ route('goods-receipts.show', $line->receipt) }}">{{ $line->receipt->receipt_number }}</a> @endif</td>
                                <td>{{ $line->expected_units }}</td><td>{{ $line->received_units ?? '—' }}</td>
                                <td>{{ $delta > 0 ? '+' : '' }}{{ $delta ?? '—' }}</td>
                                <td>{{ \App\Models\ReturnLine::STATES[$line->state] }}</td>
                                <td>{{ \App\Models\ReturnLine::CLASSIFICATIONS[$line->classification] ?? '—' }}
                                    @if ($line->inspector) <small class="block">{{ $line->inspector->name }}</small> @endif</td>
                            </tr>
                            <tr><td colspan="6">@include('returns.line')</td></tr>
                        @empty
                            <tr><td colspan="6">Todavía no hay contenido registrado.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="surface-card p-4">
            <h3 class="text-lg font-semibold">Seguimiento y comunicaciones</h3>
            @if ($manager)
                <div class="grid gap-3 mt-3">
                    @if ($case->requires_client_decision && ($open || $case->lines->contains('state', 'held')))
                        <form class="flex flex-wrap gap-3 items-end" method="post" action="{{ route('returns.act', [$case, 'client_decision']) }}">
                            @csrf @include('returns.key')
                            <label class="auth-field"><span>Decisión del cliente</span><select class="auth-input" name="outcome"><option value="approved">Conforme</option><option value="declined">No conforme</option></select></label>
                            @include('returns.reason', ['reasonLabel' => 'Referencia y mensaje del cliente'])
                            <button class="button-secondary">Registrar decisión</button>
                        </form>
                    @endif
                    <form class="flex flex-wrap gap-3 items-end" method="post" action="{{ route('returns.act', [$case, 'communicate']) }}">
                        @csrf @include('returns.key')
                        <label class="auth-field"><span>Visibilidad</span><select class="auth-input" name="visibility"><option value="internal">Nota interna</option>@if($case->client_id)<option value="client">Visible en consulta del cliente</option>@endif</select></label>
                        @include('returns.reason', ['reasonLabel' => 'Mensaje'])
                        <button class="button-secondary">Registrar comunicación</button>
                    </form>
                    @if ($open && $case->arrived_at)
                        <form class="flex flex-wrap gap-3 items-end" method="post" action="{{ route('returns.act', [$case, 'close']) }}">
                            @csrf @include('returns.key') @include('returns.reason', ['reasonLabel' => 'Cierre e incidencias conciliadas'])
                            <button class="button-primary">Cerrar expediente</button>
                            @if ($case->lines->contains('state', 'held'))
                                <p class="wms-list-subtitle">Las retenciones seguirán abiertas en el panel de calidad.</p>
                            @endif
                        </form>
                    @endif
                </div>
            @endif
            @php($captions = ['requested' => 'Solicitud desde el portal', 'authorize' => 'Autorización', 'decline' => 'Denegación', 'identify' => 'Identificación', 'arrive' => 'Llegada', 'add_line' => 'Línea añadida', 'link_line' => 'Partida vinculada', 'receive' => 'Recepción física', 'split' => 'Línea separada', 'inspect' => 'Inspección', 'decide' => 'Decisión de destino', 'communicate' => 'Comunicación', 'client_decision' => 'Decisión del cliente', 'close' => 'Resolución'])
            <ul class="grid gap-2 mt-4">
                <li class="border-b pb-2"><strong>Apertura</strong> · {{ $case->created_at->format('d/m/Y H:i') }} · {{ $case->reason }}</li>
                @foreach ($case->events as $event)
                    <li class="border-b pb-2"><strong>{{ $captions[$event->action] }}</strong> · {{ $event->created_at->format('d/m/Y H:i') }} · {{ $event->user?->name ?? 'Usuario no disponible' }}
                        @if ($event->visibility === 'client') · Visible para el cliente @endif
                        @if ($event->message)<p>{{ $event->message }}</p>@endif
                        @if ($event->action === 'split')
                            <p>Línea #{{ $event->details['split_line_id'] }} · {{ $event->details['split_expected'] }} esperadas · {{ $event->details['split_received'] ?? 'pendiente de recepción' }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
@endsection
