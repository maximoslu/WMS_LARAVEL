@extends('layouts.dashboard')

@push('head')
    @vite('resources/css/training.css')
@endpush

@section('topbar_title', 'Formación')
@section('title', 'Formación | MAXIMO WMS')

@section('content')
    <div class="academy">
        @if (session('status'))
            <p class="academy-feedback" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <ul class="academy-feedback academy-feedback--warning" role="alert">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif
        @yield('academy-content')
    </div>
@endsection
