@extends('layouts.dashboard')

@push('head')
    @vite('resources/css/dispatch-manifests.css')
@endpush

@section('topbar_title', 'Expediciones')

@section('content')
    <main class="manifest-workbench">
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
        @yield('workbench')
    </main>
@endsection
