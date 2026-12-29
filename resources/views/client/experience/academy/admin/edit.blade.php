@extends('layouts.dashboard')

@section('title', 'Editar '.$lesson['title'].' | MAXIMO Academy')
@section('topbar_title', 'Edición de MAXIMO Academy')

@section('content')
    <div class="academy">
        <nav aria-label="Edición de Academia"><a class="academy-link" href="{{ route('client-experience.admin.academy.index') }}">Volver a módulos</a></nav>
        <header class="academy-header surface-card"><h1>{{ $lesson['title'] }}</h1></header>
        @if (session('status'))<p class="alert alert-success" role="status">{{ session('status') }}</p>@endif
        @if ($errors->any())
            <ul class="alert alert-error" role="alert">
                @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        @endif

        <section class="academy-reference surface-card" aria-label="Configuración del módulo">
            <form method="post" action="{{ route('client-experience.admin.academy.update', $slug) }}" class="grid gap-3">
                @csrf
                @method('PUT')
                <label class="auth-field">Resumen<textarea class="auth-input" name="summary" maxlength="350" rows="2" required>{{ old('summary', $lesson['summary']) }}</textarea></label>
                <label class="auth-field">Ejemplo complementario ficticio<textarea class="auth-input" name="example" maxlength="1000" rows="3">{{ old('example', $lesson['editorial_example']) }}</textarea></label>
                <label class="auth-field">Instrucciones, un paso por línea<textarea class="auth-input" name="steps" maxlength="1800" rows="5" required>{{ old('steps', implode("\n", $lesson['steps'])) }}</textarea></label>
                <label class="auth-field">Publicar desde (Europe/Madrid)
                    <input class="auth-input" type="datetime-local" name="publish_at" value="{{ old('publish_at', $edition?->publish_at?->timezone('Europe/Madrid')->format('Y-m-d\TH:i')) }}">
                </label>
                <input type="hidden" name="published" value="0">
                <label><input type="checkbox" name="published" value="1" @checked(old('published', $edition?->published ?? true))> Mostrar módulo a clientes</label>
                <input type="hidden" name="challenge_published" value="0">
                @isset($lesson['challenge'])
                    <label class="auth-field">Título del reto<input class="auth-input" name="challenge_title" maxlength="100" value="{{ old('challenge_title', $lesson['challenge']['title']) }}"></label>
                    <label class="auth-field">Ejemplo complementario ficticio del reto<textarea class="auth-input" name="challenge_example" maxlength="1000" rows="3">{{ old('challenge_example', $lesson['challenge']['editorial_example']) }}</textarea></label>
                    <label><input type="checkbox" name="challenge_published" value="1" @checked(old('challenge_published', $edition?->challenge_published ?? true))> Mostrar reto con el módulo</label>
                @endisset
                <div class="flex flex-wrap gap-2">
                    <button class="button-secondary" name="intent" value="preview">Previsualizar</button>
                    <button class="button-primary" name="intent" value="save">Guardar configuración</button>
                </div>
            </form>
        </section>

        @if ($preview)
            <section class="academy-reference surface-card">
                <h2>Vista previa</h2>
                <p>{{ $lesson['summary'] }}</p>
                <h3>Caso fijo de la evaluación</h3>
                <p>{{ $lesson['example'] }}</p>
                @if (isset($lesson['challenge']) && $edition?->challenge_published)
                    <h3>{{ $lesson['challenge']['title'] }}</h3>
                    @if (filled($lesson['challenge']['editorial_example']))
                        <p>Ejemplo complementario. {{ $lesson['challenge']['editorial_example'] }}</p>
                    @endif
                    <p>{{ $lesson['challenge']['example'] }}</p>
                @endif
            </section>
            @include('client.experience.academy.content')
        @endif
    </div>
@endsection
