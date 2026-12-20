@extends('layouts.dashboard')
@section('title', 'Equipo del cliente | MAXIMO WMS')
@section('content')
<div class="client-portal">
    <a class="portal-row-action" href="{{ route('dashboard') }}">← Inicio</a>
    <section class="portal-panel">
        <h1>Equipo · {{ $company->name }}</h1>
        <p>Las cuentas delegadas acceden a las funciones que selecciones.</p>
        @if(session('status')) <p role="status">{{ session('status') }}</p> @endif
        @if(session('invitation'))
            <label>Enlace privado de activación <input class="auth-input" value="{{ session('invitation') }}" readonly></label>
            <p>Compártelo solo con la persona destinataria. Caduca en 24 horas.</p>
        @endif
        @if($errors->any()) <p role="alert">{{ $errors->first() }}</p> @endif
    </section>
    <form method="POST" class="portal-panel portal-form" action="{{ $staff ? route('portal-admin.team.store', $company) : route('client-portal.team.store') }}">
        @csrf
        <header class="portal-panel-head"><h2>Invitar a una persona</h2></header>
        <label>Nombre <input class="auth-input" name="name" required maxlength="120"></label>
        <label>Correo <input class="auth-input" name="email" type="email" required></label>
        @foreach ($actions as $action => $label)
            <label class="portal-choice"><input name="actions[]" type="checkbox" value="{{ $action }}"> {{ $label }}</label>
        @endforeach
        <label>Tu contraseña <input class="auth-input" name="current_password" type="password" autocomplete="current-password" required></label>
        <button class="button-primary portal-button">Crear invitación</button>
    </form>
    @foreach ($members as $member)
        @if ($staff || $member->portal_permissions !== null)
            <form method="POST" class="portal-panel portal-form" action="{{ $staff ? route('portal-admin.team.update', [$member->id, $company->id]) : route('client-portal.team.update', $member->id) }}">
                @csrf
                @method('PUT')
                <header class="portal-panel-head"><h2>{{ $member->name }}</h2><span>{{ $member->active ? 'Activo' : 'Inactivo' }}</span></header>
                <span>{{ $member->email }}</span>
                @if ($member->portal_permissions !== null)
                    @foreach ($actions as $action => $label)
                        <label class="portal-choice"><input name="actions[]" type="checkbox" value="{{ $action }}" @checked(in_array($action, $member->portal_permissions, true))> {{ $label }}</label>
                    @endforeach
                @else
                    <label class="portal-choice"><input name="manager" type="checkbox" value="1" @checked($member->portal_team_manager)> Puede administrar el equipo</label>
                @endif
                <label>Tu contraseña <input class="auth-input" name="current_password" type="password" autocomplete="current-password" required></label>
                <div class="portal-form-actions">
                    @if ($member->portal_permissions !== null)
                        <button class="portal-button" name="operation" value="permissions">Guardar permisos</button>
                        @if($member->active)
                            <button class="portal-button" name="operation" value="revoke">Revocar acceso</button>
                        @else
                            <button class="portal-button" name="operation" value="invite">Renovar invitación</button>
                        @endif
                    @else
                        <button class="portal-button" name="operation" value="manager">Guardar autorización</button>
                    @endif
                </div>
            </form>
        @endif
    @endforeach
    {{ $members->links() }}
</div>
@endsection
