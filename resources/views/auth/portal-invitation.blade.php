@extends('layouts.auth')
@section('title', 'Activación de cuenta de equipo | MAXIMO WMS')
@section('content')
<h1>Activa tu cuenta de equipo</h1>
<form class="portal-form" method="POST" action="{{ route('portal-invitation.accept', $token) }}">
    @csrf
    <label>Nueva contraseña <input class="auth-input" name="password" type="password" minlength="12" maxlength="72" autocomplete="new-password" required></label>
    <label>Repetir contraseña <input class="auth-input" name="password_confirmation" type="password" autocomplete="new-password" required></label>
    @error('password') <p role="alert">{{ $message }}</p> @enderror
    <button class="button-primary portal-button">Activar cuenta</button>
</form>
@endsection
