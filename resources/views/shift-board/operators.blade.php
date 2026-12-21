@extends('layouts.dashboard')

@section('title', 'Operarios de almacén | MAXIMO WMS')
@section('content')
    <div class="surface-card compact-card">
        <h1>Operarios de almacén</h1>
        <p>Las cuentas de Operario acceden por Terminal PDA. Habilita cada par cliente y nave y asigna su PIN desde la gestión del terminal.</p>
        <p><a href="{{ route('shift-board.index') }}">Panel de turno</a> · <a href="{{ route('pda.admin') }}">Gestionar Terminal PDA</a></p>
        @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
        @if ($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
        <h2>Nuevo operario</h2>
        <form method="POST" action="{{ route('warehouse-operators.store') }}" class="item-filter-form">
            @csrf
            <label>Nombre <input class="auth-input" name="name" required maxlength="150"></label>
            <label>Correo de trabajo <input class="auth-input" type="email" name="email" required maxlength="255"></label>
            <button type="submit" class="button-primary">Crear operario</button>
        </form>
    </div>
    <section class="surface-card compact-card" aria-label="Cuentas de operario">
        @forelse ($operators as $operator)
            <form method="POST" action="{{ route('warehouse-operators.update', $operator->id) }}" class="item-filter-form">
                @csrf
                @method('PATCH')
                <label>Nombre <input class="auth-input" name="name" value="{{ $operator->name }}" maxlength="150" required></label>
                <label>Correo <input class="auth-input" name="email" type="email" value="{{ $operator->email }}" maxlength="255" required></label>
                <label><input type="checkbox" name="active" value="1" @checked($operator->active)> Activo</label>
                <button type="submit" class="button-secondary">Guardar cambios</button>
            </form>
        @empty
            <p>Todavía no hay cuentas de Operario.</p>
        @endforelse
        {{ $operators->links() }}
    </section>
@endsection
