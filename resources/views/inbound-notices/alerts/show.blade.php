@extends('layouts.dashboard')

@section('title', 'Alerta '.$alert->notice->referenceCode().' | MAXIMO WMS')
@section('topbar_title', 'Alerta de recepción')

@section('content')
    <x-breadcrumbs :items="[
        ['label' => 'Alertas de recepción', 'href' => route('inbound-notices.alerts.index')],
        ['label' => $alert->notice->referenceCode()],
    ]" />
    <div class="wms-list-page">
        @if (session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-error" role="alert">{{ $errors->first() }}</div>
        @endif

        <section class="surface-card compact-card wms-list-header">
            <div class="wms-list-heading">
                <h2 class="ops-page-title page-title-compact">Alerta {{ $alert->notice->referenceCode() }}</h2>
                <p>{{ $alert->notice->client->name }} · {{ $alert->notice->warehouse->name }}</p>
                <p>Área responsable · Recepción</p>
                <p>{{ $alert->priorityLabel() }} · {{ $alert->statusLabel() }}</p>
                <p class="wms-list-subtitle">
                    Fecha prevista {{ $alert->expected_on->format('d/m/Y') }} · {{ number_format($alert->pending_units, 0, ',', '.') }} uds en la última evaluación.
                </p>
                @if ($alert->acknowledged_at)
                    <p class="wms-list-subtitle">Revisada por {{ $alert->acknowledgedBy?->name ?? 'Usuario desvinculado' }}.</p>
                @endif
            </div>
            <div class="wms-list-actions">
                <a class="button-secondary compact-button" href="{{ route('inbound-notices.show', $alert->notice) }}">Abrir aviso</a>
                @if ($canReview && $alert->resolved_at === null)
                    <form method="POST" action="{{ route('inbound-notices.alerts.review', $alert) }}">
                        @csrf
                        @if ($alert->acknowledged_at === null)
                            <button class="button-primary compact-button" type="submit" name="action" value="acknowledge">Reconocer</button>
                        @endif
                        <button class="button-secondary compact-button" type="submit" name="action" value="check">Comprobar resolución</button>
                    </form>
                @endif
            </div>
        </section>

        <section class="surface-card compact-card wms-table-panel" aria-labelledby="inbound-alert-history-title">
            <div class="wms-table-toolbar">
                <div>
                    <h3 id="inbound-alert-history-title">Historial</h3>
                    <p>Reconocer registra la revisión. La resolución se registra cuando desaparece la condición del aviso.</p>
                </div>
            </div>
            <ul class="space-y-2 px-4 pb-4">
                @forelse ($history as $event)
                    <li class="rounded-lg border border-slate-200 px-3 py-2">
                        <p>{{ $event->description }}</p>
                        <small class="block text-slate-600">
                            {{ $event->occurred_at?->timezone('Europe/Madrid')->format('d/m/Y H:i') }}
                            · {{ $event->user_name ?: 'Evaluación automática' }}
                        </small>
                    </li>
                @empty
                    <li>Todavía no hay actuaciones registradas.</li>
                @endforelse
            </ul>
        </section>
        @if ($history->hasPages())
            <div class="pagination-card surface-card compact-card">{{ $history->links() }}</div>
        @endif
    </div>
@endsection
