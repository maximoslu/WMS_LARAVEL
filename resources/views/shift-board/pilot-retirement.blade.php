@extends('layouts.dashboard')

@section('title', 'Retirada técnica del piloto')
@section('content')
    @php
        $labels = [
            'requested' => 'Cerrado protegido · expediente abierto',
            'counted' => 'Cerrado protegido · recuento firmado',
            'reviewed' => 'Cerrado protegido · cotejo firmado',
            'prepared' => 'Retirada preparada',
            'retired' => 'Retirado · operativa ordinaria bloqueada',
            'recounted' => 'Retirado · segundo recuento firmado',
            'rechecked' => 'Retirado · segundo cotejo firmado',
            'authorized' => 'Retirado · reapertura autorizada, todavía bloqueada',
            'reopened' => 'Operativa ordinaria habilitada',
            'incident' => 'Con incidencia · operativa ordinaria bloqueada',
            'cancelled' => 'Cerrado protegido · expediente cancelado',
        ];
        $actionsLabels = [
            'request' => 'Solicitar retirada', 'count' => 'Firmar recuento físico', 'review' => 'Firmar cotejo WMS',
            'authorize' => 'Autorizar ventana y ejecutor', 'retire' => 'Ejecutar retirada', 'reopen' => 'Ejecutar reapertura',
            'cancel' => 'Cancelar preparación', 'incident' => 'Registrar incidencia', 'recover' => 'Autorizar recuperación',
        ];
    @endphp
    <section class="page-card">
        <h1>Retirada técnica del piloto</h1>
        <p>{{ $warehouse->name }} · {{ $warehouse->client?->name }}</p>
        <p role="status">{{ $case ? $labels[$case->state] : 'Sin expediente de retirada' }}</p>
        @if (session('retirement_receipt'))
            <p><a href="{{ route('putaway-retirement.event', [$clientId, $warehouse->id, session('retirement_receipt')]) }}">Consultar comprobante de la actuación</a></p>
        @endif
        @if ($errors->any())
            <ul role="alert">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif
        <h2>Ubicaciones del perímetro</h2>
        <ul>
            @foreach ($members as $member)
                <li>{{ $member->fullDisplayLabel() }} · ID {{ $member->id }}</li>
            @endforeach
        </ul>
        @if (in_array('count', $actions, true))
            <p><a href="{{ route('putaway-retirement.template', [$clientId, $warehouse->id]) }}" target="_blank" rel="noopener">Consultar las partidas registradas en WMS</a></p>
            <p>Registra en el parte los datos observados físicamente, incluidas las ubicaciones vacías y la custodia.</p>
        @endif
        @if ($actions !== [])
            <form method="POST" action="{{ route('putaway-retirement.update', [$clientId, $warehouse->id]) }}" class="item-form">
                @csrf
                <input type="hidden" name="operation_key" value="{{ old('operation_key', (string) Illuminate\Support\Str::uuid()) }}">
                @if ($case)
                    <input type="hidden" name="retirement_id" value="{{ $case->id }}">
                    <input type="hidden" name="version" value="{{ $case->version }}">
                @endif
                <label class="auth-label">Actuación
                    <select class="auth-input" name="action">
                        @foreach ($actions as $action)
                            <option value="{{ $action }}" @selected(old('action') === $action)>{{ $actionsLabels[$action] }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="auth-label">Motivo
                    <textarea class="auth-input" name="reason" maxlength="1000" required>{{ old('reason') }}</textarea>
                </label>
                <label class="auth-label">Datos de la actuación en JSON
                    <textarea class="auth-input" name="payload" rows="8">{{ old('payload') }}</textarea>
                </label>
                <details>
                    <summary>Campos del expediente</summary>
                    <ul>
                        <li>Solicitud: <code>scope</code>, con <code>location_id</code> y <code>role</code> (<code>origin</code>, <code>destination</code> o <code>both</code>) por ubicación.</li>
                        <li>Recuento: <code>counted_at</code> con desplazamiento horario, <code>physical</code>, <code>part_reference</code> y <code>custody</code>. Para cada partida en origen, indica <code>batch_id</code>, <code>location_id</code>, <code>custodian</code> y <code>handover</code>.</li>
                        <li>Autorización: <code>executor_id</code>, <code>starts_at</code> y <code>ends_at</code> con desplazamiento horario.</li>
                        <li>Cotejo, ejecución, incidencia o recuperación: <code>part_reference</code> del expediente firmado.</li>
                    </ul>
                </details>
                <button class="button-primary" type="submit">Registrar actuación</button>
            </form>
        @endif
        @if ($history->isNotEmpty())
            <h2>Comprobantes del expediente</h2>
            <ul>
                @foreach ($history as $event)
                    <li>
                        <a href="{{ route('putaway-retirement.event', [$clientId, $warehouse->id, $event['result']['operation_key']]) }}">
                            {{ $actionsLabels[$event['action']] }} · {{ $event['at'] }}
                        </a>
                    </li>
                @endforeach
            </ul>
            {{ $history->links() }}
        @endif
    </section>
@endsection
