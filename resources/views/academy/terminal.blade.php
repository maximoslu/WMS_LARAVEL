<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Academia MAXIMO · Terminal PDA</title>
    @vite('resources/css/pda-terminal.css')
</head>
<body class="pda-body">
<div class="pda-shell">
    <header class="pda-topbar">
        <img src="{{ asset('brand/maximo-logo-horizontal.png') }}" width="108" height="46" alt="Máximo Servicios Logísticos">
        <span class="pda-product">Academia MAXIMO</span>
    </header>
    <main class="pda-main academy">
        <a class="pda-button pda-button--secondary" href="{{ route('pda.terminal') }}">← Volver a tareas</a>
        <section class="pda-card academy-reference" aria-labelledby="pda-academy-title">
            <h1 id="pda-academy-title">Guías del terminal PDA</h1>
            @foreach ($guides as $guide)
                <details id="{{ $guide['slug'] }}">
                    <summary>{{ $guide['title'] }}</summary>
                    <p>{{ $guide['summary'] }}</p>
                    @include('academy.steps', ['imageRoute' => 'pda.academy.image'])
                </details>
            @endforeach
        </section>
    </main>
</div>
</body>
</html>
