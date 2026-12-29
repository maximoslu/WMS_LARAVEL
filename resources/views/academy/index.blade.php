@extends('layouts.dashboard')

@section('title', 'Academia MAXIMO | MAXIMO WMS')

@section('content')
    <div class="academy">
        <header class="academy-header surface-card">
            <x-module-icon name="academy" class="academy-header-icon" />
            <div>
                <h1>Academia MAXIMO</h1>
                <p>Guías y ayuda para las operaciones del WMS.</p>
            </div>
        </header>

        <section class="academy-reference surface-card" aria-labelledby="academy-practice">
            <h2 id="academy-practice">Prácticas en el laboratorio</h2>
            <p>Desde Servidor_MONGE, abre la instancia de pruebas con tu cuenta de ensayo. En Formación puedes practicar la conciliación de una expedición parcial con datos ficticios.</p>
            <a class="academy-link" href="http://127.0.0.1:18102/">Abrir la instancia de pruebas en Servidor_MONGE</a>
        </section>

        <form action="{{ route('academy.index') }}" method="GET" class="academy-filters surface-card" role="search" aria-label="Buscar en Academia MAXIMO">
            <label for="academy-query">Buscar guías y ayuda
                <input id="academy-query" name="q" type="search" value="{{ $query }}" placeholder="Ej. lote, albarán o picking" maxlength="100">
            </label>
            <label for="academy-department">Departamento
                <select id="academy-department" name="departamento">
                    <option value="">Todos</option>
                    @foreach ($departments as $key => $label)
                        <option value="{{ $key }}" @selected($department === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label for="academy-topic">Operación
                <select id="academy-topic" name="operacion">
                    <option value="">Todas</option>
                    @foreach ($topics as $key => $item)
                        <option value="{{ $key }}" @selected($topic === $key)>{{ $item['label'] }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit" class="button-primary">Buscar</button>
            @if ($query !== '' || $department !== '' || $topic !== '')
                <a class="academy-link" href="{{ route('academy.index') }}">Limpiar</a>
            @endif
        </form>

        @if (collect($reference)->filter()->isNotEmpty())
            <nav class="academy-jump" aria-label="Secciones de la Academia">
                @foreach ($reference as $title => $items)
                    @if ($items !== [])
                        <a class="academy-link" href="#{{ Str::slug($title) }}">{{ $title }}</a>
                    @endif
                @endforeach
            </nav>
        @endif

        <section aria-labelledby="academy-guides">
            <div class="academy-section-title">
                <h2 id="academy-guides">Guías</h2>
                <span>{{ count($guides) }} {{ count($guides) === 1 ? 'guía' : 'guías' }}</span>
            </div>
            <div class="academy-grid">
                @forelse ($guides as $guide)
                    <article class="academy-card surface-card">
                        <span class="academy-card-icon">
                            <x-module-icon :name="$topics[$guide['topic']]['icon']" />
                        </span>
                        <div>
                            <p class="academy-card-meta">{{ $departments[$guide['department']] }} · {{ $topics[$guide['topic']]['label'] }}</p>
                            <h3><a href="{{ route('academy.show', $guide['slug']) }}">{{ $guide['title'] }}</a></h3>
                            <p>{{ $guide['summary'] }}</p>
                        </div>
                    </article>
                @empty
                    <p class="academy-empty surface-card">No hay guías que coincidan. Prueba otro término o limpia los filtros.</p>
                @endforelse
            </div>
        </section>

        @foreach ($reference as $title => $items)
            @if ($items !== [])
                <section id="{{ Str::slug($title) }}" class="academy-reference surface-card" aria-label="{{ $title }}">
                    <h2>{{ $title }}</h2>
                    @foreach ($items as $item)
                        <details>
                            <summary>{{ $item['title'] }}</summary>
                            <p>{{ $item['text'] }}</p>
                        </details>
                    @endforeach
                </section>
            @endif
        @endforeach
    </div>
@endsection
