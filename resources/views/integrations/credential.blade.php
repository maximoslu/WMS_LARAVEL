@extends('integrations.layout')

@section('title', 'Credencial de laboratorio | MAXIMO WMS')

@section('integration-content')
    <section class="manifest-card">
        <h2>{{ $connection->name }}</h2>
        <p>Copia estos valores ahora. Esta pantalla se muestra una sola vez.</p>
        <p><label for="integration-token">Token Bearer</label><br><input id="integration-token" class="w-full" readonly value="{{ $token }}" autocomplete="off"></p>
        @if ($secret)
            <p><label for="integration-signing">Clave de firma de eventos</label><br><input id="integration-signing" class="w-full" readonly value="{{ $secret }}" autocomplete="off"></p>
        @endif
        <a class="manifest-button" href="{{ route('integration-admin.index') }}">Volver a Integraciones</a>
    </section>
@endsection
