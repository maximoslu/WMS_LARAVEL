@extends('layouts.dashboard')

@section('title', 'Terminales PDA')

@section('content')
    <div class="page-header"><h1>Terminales PDA</h1></div>
    @if (session('status'))
        <p role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <ul role="alert">
            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif

    <div class="card">
        <h2>Registrar este navegador</h2>
        <p>Registra el equipo desde el navegador que utilizará Almacén. Cierra la sesión administrativa antes de entregar el equipo.</p>
        <form method="post" action="{{ route('pda.devices.store') }}">
            @csrf
            <label>Nombre del equipo <input class="auth-input" name="label" maxlength="100" required></label>
            @include('pda.scope', ['scopeLabel' => 'Nave del equipo'])
            <button type="submit" class="button-primary">Registrar dispositivo</button>
        </form>
        <p><a href="{{ route('pda.terminal') }}">Abrir terminal PDA</a></p>
    </div>

    <div class="card">
        <h2>PIN de operario</h2>
        <form method="post" action="{{ route('pda.pins.store') }}">
            @csrf
            <label>Operario
                <select class="auth-input" name="user_id" required>
                    <option value="">Selecciona un operario</option>
                    @foreach ($operators as $operator)
                        <option value="{{ $operator->id }}">{{ $operator->name }} · {{ $operator->email }}</option>
                    @endforeach
                </select>
            </label>
            @include('pda.scope', ['scopeLabel' => 'Nave del PIN'])
            <label>PIN personal <input class="auth-input" type="password" name="pin" inputmode="numeric" pattern="[0-9]{6,12}" minlength="6" maxlength="12" autocomplete="new-password" required></label>
            <label>Repetir PIN <input class="auth-input" type="password" name="pin_confirmation" inputmode="numeric" pattern="[0-9]{6,12}" minlength="6" maxlength="12" autocomplete="new-password" required></label>
            <button type="submit" class="button-primary">Guardar PIN</button>
        </form>
    </div>

    <div class="card">
        <h2>Dispositivos registrados</h2>
        @forelse ($devices as $device)
            <div>
                <strong>{{ $device->label }}</strong> · Cliente {{ $device->client_id }} · Nave {{ $device->warehouse_id }}
                @if ($device->revoked_at)
                    <span>Revocado</span>
                @else
                    <form method="post" action="{{ route('pda.devices.destroy', $device->id) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="button-secondary">Revocar dispositivo</button>
                    </form>
                @endif
            </div>
        @empty
            <p>No hay dispositivos en tu ámbito.</p>
        @endforelse
    </div>

    <div class="card">
        <h2>Credenciales de operario</h2>
        @forelse ($credentials as $credential)
            <div>
                <strong>{{ $operators->firstWhere('id', $credential->user_id)?->name ?? 'Operario #'.$credential->user_id }}</strong>
                · Cliente {{ $credential->client_id }} · Nave {{ $credential->warehouse_id }}
                @if ($credential->revoked_at)
                    <span>Revocada</span>
                @else
                    <form method="post" action="{{ route('pda.pins.destroy', $credential->user_id) }}">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="client_id" value="{{ $credential->client_id }}">
                        <input type="hidden" name="warehouse_id" value="{{ $credential->warehouse_id }}">
                        <button type="submit" class="button-secondary">Revocar PIN</button>
                    </form>
                @endif
            </div>
        @empty
            <p>No hay credenciales en tu ámbito.</p>
        @endforelse
    </div>
    @vite('resources/js/pda-terminal.js')
@endsection
