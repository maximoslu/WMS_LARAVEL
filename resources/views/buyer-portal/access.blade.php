@extends('layouts.auth')

@section('title', 'Acceso a mi compra | MAXIMO WMS')

@section('content')
    <h1>Mi compra</h1>
    <p>Introduce el código facilitado para consultar tu compra y gestionar su devolución.</p>

    <form class="portal-form" method="POST" action="{{ route('buyer-portal.authenticate') }}">
        @csrf
        <label for="buyer-access-code">Código de acceso</label>
        <input id="buyer-access-code" class="auth-input" name="buyer_access_code" type="password"
            spellcheck="false" autocapitalize="off" autocomplete="off" maxlength="512" required>
        <button class="button-primary portal-button" type="submit">Consultar mi compra</button>
    </form>
@endsection
