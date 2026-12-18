@extends('layouts.auth')
@section('title', 'Verificación de acceso | MAXIMO WMS')
@section('content')
<h1>Verificación de acceso</h1>
<form class="portal-form" method="POST" action="{{ route('login.two-factor.verify') }}">
    @csrf
    <label>Código de tu aplicación o código de recuperación
        <input class="auth-input" name="code" type="text" autocomplete="one-time-code" maxlength="32" required autofocus>
    </label>
    @error('code') <p role="alert">{{ $message }}</p> @enderror
    <button class="button-primary portal-button">Verificar acceso</button>
    <a class="portal-row-action" href="{{ route('login') }}">Volver al acceso</a>
</form>
@endsection
