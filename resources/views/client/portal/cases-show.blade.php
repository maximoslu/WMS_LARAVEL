@extends('layouts.dashboard')
@section('title', 'Detalle de atención | MAXIMO WMS')
@section('content')
<div class="client-portal">
    <a class="portal-row-action" href="{{ route($staff ? 'portal-admin.cases.index' : 'client-portal.cases.index') }}">← Historial de casos</a>
    <section class="portal-panel">
        <h1>{{ $case->subject }}</h1>
        <p>{{ \App\Models\PortalCase::CATEGORIES[$case->category] }} · {{ \App\Models\PortalCase::STATES[$case->status] }}@if($staff) · {{ $case->client->name }}@endif</p>
        <p>{{ $case->assignee ? 'Responsable: '.$case->assignee->name : 'Pendiente de asignación' }}</p>
        @if ($case->return_public_id)
            @if ($staff)
                <p>Conversación vinculada al expediente de devolución {{ $case->return_public_id }}.</p>
            @else
                <a class="portal-row-action" href="{{ route('client-portal.returns.show', $case->return_public_id) }}">Ver devolución vinculada</a>
            @endif
        @endif
    </section>
    <section class="portal-panel">
        <header class="portal-panel-head"><h2>Conversación</h2></header>
        <ul class="portal-list">
            @foreach ($messages as $message)
                <li>
                    <span class="portal-list-title">
                        <strong>{{ $message->from_staff ? 'Administración' : ($message->author?->name ?? 'Cliente') }}</strong>
                        <small>{{ $message->created_at->timezone('Europe/Madrid')->format('d/m/Y H:i') }}</small>
                        <span class="portal-address">{{ $message->body }}</span>
                        @if ($message->attachment_name)
                            <a class="portal-row-action" href="{{ route($staff ? 'portal-admin.cases.download' : 'client-portal.cases.download', [$case->public_id, $message->id]) }}">Descargar {{ $message->attachment_name }}</a>
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>
        {{ $messages->links() }}
    </section>
    @if ($staff || $case->status !== 'resolved')
        <form class="portal-panel portal-form" method="POST" action="{{ route($staff ? 'portal-admin.cases.reply' : 'client-portal.cases.reply', $case->public_id) }}" enctype="multipart/form-data">
            @csrf
            <header class="portal-panel-head"><h2>Responder</h2></header>
            @if ($staff)
                <label>Estado
                    <select class="auth-input" name="status">
                        @foreach (\App\Models\PortalCase::STATES as $value => $label)
                            <option value="{{ $value }}" @selected(old('status', $case->status) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="portal-choice"><input type="checkbox" name="assign" value="1"> Asignarme el caso</label>
            @endif
            @include('client.portal.case-fields')
            <button type="submit" class="button-primary portal-button">Enviar respuesta</button>
        </form>
    @endif
</div>
@endsection
