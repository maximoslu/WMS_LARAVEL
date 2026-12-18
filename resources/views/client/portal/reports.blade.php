@extends('layouts.dashboard')
@section('title', 'Informes privados | MAXIMO WMS')
@section('content')
<div class="client-portal">
    <a class="portal-row-action" href="{{ route('dashboard') }}">← Inicio</a>
    <section class="portal-panel">
        <h1>Informes privados</h1>
        <p>Genera un Excel o programa su entrega en tu cuenta. Movimientos y actividad cubren 30 días.</p>
        @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
        @if ($errors->any()) <p role="alert">{{ $errors->first() }}</p> @endif
    </section>
    <div class="portal-grid">
        <form method="POST" class="portal-panel portal-form" action="{{ route('client-portal.reports.generate') }}">
            @csrf
            <header class="portal-panel-head"><h2>Generar ahora</h2></header>
            @foreach ($reportTypes as $key => $label)
                <label class="portal-choice"><input type="checkbox" name="types[]" value="{{ $key }}" checked> {{ $label }}</label>
            @endforeach
            <button class="button-primary portal-button">Generar y descargar</button>
        </form>
        <form method="POST" class="portal-panel portal-form" action="{{ route('client-portal.reports.schedule') }}">
            @csrf
            @method('PUT')
            <header class="portal-panel-head"><h2>Programación</h2></header>
            <label>Frecuencia
                <select class="auth-input" name="cadence">
                    @foreach (['off' => 'Desactivada', 'daily' => 'Diaria', 'weekly' => 'Semanal', 'monthly' => 'Mensual'] as $value => $label)
                        <option value="{{ $value }}" @selected(($schedule->cadence ?? 'off') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            @php($scheduledTypes = $schedule ? json_decode($schedule->report_types, true) : array_keys($reportTypes))
            @foreach ($reportTypes as $key => $label)
                <label class="portal-choice"><input type="checkbox" name="types[]" value="{{ $key }}" @checked(in_array($key, $scheduledTypes, true))> {{ $label }}</label>
            @endforeach
            <p>Cuenta destinataria: {{ auth()->user()->name }}.</p>
            @if ($schedule)<small>Próxima entrega {{ \Carbon\CarbonImmutable::parse($schedule->next_due_at)->timezone('Europe/Madrid')->format('d/m/Y H:i') }}.</small>@endif
            <button class="button-primary portal-button">Guardar programación</button>
        </form>
    </div>
    <section class="portal-panel">
        <header class="portal-panel-head"><h2>Historial de informes</h2></header>
        <ul class="portal-list">
            @forelse ($reports as $report)
                <li><span>{{ \Carbon\CarbonImmutable::parse($report->created_at)->timezone('Europe/Madrid')->format('d/m/Y H:i') }} · {{ $report->scheduled_for ? 'Programado' : 'Manual' }}</span>
                    <a class="portal-row-action" href="{{ route('client-portal.reports.download', $report->public_id) }}">Descargar Excel</a></li>
            @empty
                <li class="portal-empty">Aún no tienes informes generados.</li>
            @endforelse
        </ul>
        {{ $reports->links() }}
    </section>
</div>
@endsection
