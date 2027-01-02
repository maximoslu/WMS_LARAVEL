@extends('layouts.auth')

@section('title', 'Cambiar contraseña | MAXIMO WMS')

@section('content')
    <div class="auth-header">
        <h1 class="auth-title">Cambiar contraseña</h1>
        <p class="auth-subtitle">Usa al menos 12 caracteres para tu nueva contraseña.</p>
    </div>
    <form method="POST" action="{{ route('operator.password.update') }}" class="auth-form">
        @csrf
        @method('PUT')
        <label class="auth-field">
            <span>Contraseña actual</span>
            <input type="password" name="current_password" class="auth-input" autocomplete="current-password" required autofocus>
        </label>
        <label class="auth-field">
            <span>Nueva contraseña</span>
            <input type="password" name="password" class="auth-input" autocomplete="new-password" minlength="12" required>
        </label>
        <label class="auth-field">
            <span>Repite la nueva contraseña</span>
            <input type="password" name="password_confirmation" class="auth-input" autocomplete="new-password" minlength="12" required>
        </label>
        <button type="submit" class="auth-button button-primary">Guardar contraseña</button>
    </form>
    <form method="POST" action="{{ route('logout') }}" class="auth-actions">
        @csrf
        <button type="submit" class="button-secondary">Cerrar sesión</button>
    </form>
@endsection
