@extends('layouts.dashboard')

@section('title', 'Avisos de entrada | MAXIMO WMS')
@section('topbar_title', 'Avisos de entrada')

@section('content')
    <div class="client-portal">
        <a class="portal-row-action" href="{{ route('dashboard') }}">← Portal del cliente</a>
        <section class="portal-panel">
            <h1>Avisos de entrada</h1>
            <p>Consulta los avisos previos registrados por Administración. Para comunicar una próxima llegada, solicita una cita de entrada.</p>
            <a class="portal-button" href="{{ route('bookings.create') }}">Solicitar cita de entrada</a>
        </section>
        <section class="portal-panel" aria-labelledby="portal-notices-list">
            <header class="portal-panel-head"><h2 id="portal-notices-list">Avisos registrados</h2></header>
            <ul class="portal-list">
                @forelse ($notices as $notice)
                    <li>
                        <span class="portal-list-title">
                            <strong>{{ $notice->referenceCode() }}</strong>
                            <small>{{ $notice->expected_on?->format('d/m/Y') ?? 'Sin fecha prevista' }} · {{ number_format($notice->lines_sum_expected_units ?? 0, 0, ',', '.') }} unidades previstas</small>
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
