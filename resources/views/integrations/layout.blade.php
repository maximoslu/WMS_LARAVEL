@extends('layouts.dashboard')

@push('head')
    @vite('resources/css/dispatch-manifests.css')
@endpush

@section('topbar_title', 'Integraciones')

@section('content')
    <main class="manifest-workbench">
        <header class="manifest-hero">
            <div>
                <p class="manifest-label">Administración · Laboratorio</p>
                <h1>Integraciones</h1>
                <p>Gestiona las credenciales por cliente y revisa el resultado de las operaciones.</p>
            </div>
            <a href="{{ route('dashboard') }}" class="manifest-button manifest-button--light">Volver a Hoy</a>
        </header>
        @if (session('status'))
            <p class="manifest-message" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <ul class="manifest-message manifest-message--error" role="alert">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif
        @yield('integration-content')
    </main>
@endsection
