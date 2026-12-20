@extends('layouts.dashboard')
@section('title', 'Solicitar devolución | MAXIMO WMS')
@section('content')
<div class="client-portal">
    <a class="portal-row-action" href="{{ route('client-portal.returns.index') }}">← Devoluciones</a>
    <section class="portal-panel">
        <h1>Solicitar devolución</h1>
        <p>Selecciona una expedición propia y añade las cantidades que quieres devolver desde una misma nave.</p>
    </section>
    @if($errors->any())
        <section class="portal-panel" role="alert">
            <ul>@foreach($errors->all() as $error) <li>{{ $error }}</li> @endforeach</ul>
        </section>
    @endif
    <form method="GET" action="{{ route('client-portal.return-request.create') }}" class="portal-panel portal-form">
        <label>Expedición
            <select name="dispatch_id" class="auth-input" required>
                <option value="">Selecciona una expedición</option>
                @foreach ($dispatches as $dispatch)
                    <option value="{{ $dispatch->id }}" @selected(($options['dispatch_id'] ?? null) === $dispatch->id)>{{ $dispatch->dispatchNumber() }} · {{ $dispatch->sent_at?->format('d/m/Y') }}</option>
                @endforeach
            </select>
        </label>
        <button class="portal-button">Ver partidas</button>
    </form>
    @if ($options)
        <form method="POST" action="{{ route('client-portal.return-request.store') }}" class="portal-panel portal-form">
            @csrf
            <input type="hidden" name="dispatch_id" value="{{ $options['dispatch_id'] }}">
            <input type="hidden" name="operation_key" value="{{ old('operation_key', $operationKey) }}">
            <header class="portal-panel-head"><h2>{{ $options['expedition'] }}@if($options['order']) · {{ $options['order'] }}@endif</h2></header>
            @forelse (collect($options['lines'])->where('requestable_units', '>', 0)->take(100) as $index => $line)
                <label>{{ $line['sku'] }} · {{ $line['lot'] }} · {{ $line['warehouse'] }} · Hasta {{ $line['requestable_units'] }} ud.
                    <input type="hidden" name="lines[{{ $index }}][movement_id]" value="{{ $line['movement_id'] }}">
                    <input class="auth-input" type="number" name="lines[{{ $index }}][quantity]" min="1" max="{{ $line['requestable_units'] }}" value="{{ old('lines.'.$index.'.quantity') }}">
                </label>
            @empty
                <p>No hay unidades disponibles para solicitar devolución en esta expedición.</p>
            @endforelse
            @if (collect($options['lines'])->contains(fn ($line) => $line['requestable_units'] > 0))
                <label>Referencia propia (opcional) <input class="auth-input" name="external_reference" maxlength="120" value="{{ old('external_reference') }}"></label>
                <label>Motivo <textarea name="reason" class="auth-input" required maxlength="1000" rows="3">{{ old('reason') }}</textarea></label>
                <button class="button-primary portal-button">Registrar solicitud</button>
            @endif
        </form>
    @endif
</div>
@endsection
