@extends('layouts.dashboard')

@section('title', 'Editar ubicacion | MAXIMO WMS')

@section('content')
    @if (session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif

    @if ($canConfigureCapacity)
        <p><a href="{{ route('locations.capacity.edit', $location) }}" class="button-secondary compact-button">Capacidad y acreditaciones</a></p>
    @endif

    @include('locations._form')
@endsection

