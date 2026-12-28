@extends('layouts.dashboard')

@section('title', $guide['title'].' | Academia MAXIMO')

@section('content')
    <article class="academy academy-lesson">
        <nav class="academy-jump" aria-label="Navegación de la guía">
            <a class="academy-link" href="{{ route('academy.index', ['departamento' => $guide['department']]) }}">← Academia MAXIMO</a>
        </nav>

        <header class="academy-header surface-card">
            <x-module-icon :name="\App\Support\AcademyCatalog::TOPICS[$guide['topic']]['icon']" class="academy-header-icon" />
            <div>
                <p class="academy-lesson-meta">{{ \App\Support\AcademyCatalog::DEPARTMENTS[$guide['department']] }}</p>
                <h1>{{ $guide['title'] }}</h1>
                <p>{{ $guide['summary'] }}</p>
                <a class="button-primary academy-operation" href="{{ route($guide['route']) }}">Abrir pantalla en el WMS</a>
            </div>
        </header>

        @include('academy.steps')

        <p class="academy-version">Versión {{ $guide['version'] ?? '1.0' }} · {{ \App\Support\AcademyCatalog::DEPARTMENTS[$guide['department']] }}</p>
    </article>
@endsection
