@extends('layouts.dashboard')

@section('title', 'Editar cliente | MAXIMO WMS')
@section('topbar_title', 'Editar cliente')

@section('content')
    @php
        $actor = auth()->user();
        $pilotConfigured = \App\Http\Middleware\EnsureClientPortalSelfService::enabled()
            && \App\Http\Middleware\EnsureClientPortalSelfService::pilotMode();
        $pilotGranted = $client->portal_self_service_pilot_enabled;
        $showPortalPilot = $actor?->active && $actor->canAccessRole(\App\Models\Role::ADMINISTRACION)
            && ($actor->client_id === null || $actor->client_id === $client->id)
            && ($pilotConfigured || $pilotGranted);
    @endphp
    @include('clients._form')
@endsection

