@extends('layouts.dashboard')
@section('title', 'Acceso de equipo | MAXIMO WMS')
@section('content')
<div class="client-portal">
    <section class="portal-panel">
        <h1>{{ auth()->user()->client->name }}</h1>
        <p>Acceso delegado</p>
        <div class="portal-form-actions">
            @foreach (['cases' => ['client-portal.cases.index', 'Conversaciones'], 'reports' => ['client-portal.reports.index', 'Informes'], 'returns' => ['client-portal.returns.index', 'Devoluciones']] as $action => [$target, $label])
                @if (in_array($action, auth()->user()->portal_permissions, true))
                    <a class="portal-button" href="{{ route($target) }}">{{ $label }}</a>
                @endif
            @endforeach
            <a class="portal-button" href="{{ route('profile.security.index') }}">Seguridad de mi cuenta</a>
            <a class="portal-button" href="{{ route('notifications.index') }}">Notificaciones</a>
        </div>
    </section>
    @include('client.portal.extension-links', ['extensions' => \App\Support\ClientPortalExtensions::forUser(auth()->user())])
    <section class="portal-panel">@include('client.portal.preference-form')</section>
</div>
@endsection
