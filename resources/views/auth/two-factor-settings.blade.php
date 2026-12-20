@extends('layouts.dashboard')
@section('title', 'Seguridad de la cuenta | MAXIMO WMS')
@section('content')
<div class="client-portal">
    <a class="portal-row-action" href="{{ route('dashboard') }}">← Inicio</a>
    <section class="portal-panel">
        <h1>Autenticación de doble factor</h1>
        <p>{{ $enabled ? 'Activa en esta cuenta.' : 'Puedes activarla con una aplicación de autenticación.' }}</p>
        @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
        @if ($errors->any()) <p role="alert">{{ $errors->first() }}</p> @endif
    </section>
    @if ($recoveryCodes)
        <section class="portal-panel">
            <h2>Códigos de recuperación de un solo uso</h2>
            <p>Guárdalos fuera de esta página. Solo se muestran una vez.</p>
            <ul>@foreach ($recoveryCodes as $code) <li><code>{{ $code }}</code></li> @endforeach</ul>
        </section>
    @endif
    @if ($enabled)
        <form action="{{ route('profile.security.disable') }}" method="POST" class="portal-panel portal-form">
            @csrf
            <label>Contraseña actual <input class="auth-input" name="password" type="password" required autocomplete="current-password"></label>
            <label>Código de la aplicación o de recuperación <input class="auth-input" name="code" type="text" required autocomplete="one-time-code"></label>
            <button class="portal-button">Revocar doble factor</button>
        </form>
    @elseif ($secret)
        <form action="{{ route('profile.security.enable') }}" method="POST" class="portal-panel portal-form">
            @csrf
            <p>Escanea el código QR o introduce la clave en tu aplicación.</p>
            <div class="portal-qr">{!! $qr !!}</div>
            <p><code>{{ $secret }}</code></p>
            <label>Código de seis dígitos <input class="auth-input" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code"></label>
            <button class="button-primary portal-button">Confirmar inscripción</button>
        </form>
    @else
        <form action="{{ route('profile.security.start') }}" method="POST" class="portal-panel portal-form">
            @csrf
            <label>Contraseña actual <input class="auth-input" name="password" type="password" required autocomplete="current-password"></label>
            <button class="button-primary portal-button">Preparar inscripción</button>
        </form>
    @endif
</div>
@endsection
