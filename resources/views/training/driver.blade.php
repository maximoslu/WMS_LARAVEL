<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Guía del conductor | MAXIMO WMS</title>
    @vite('resources/css/training.css')
</head>
<body class="academy-driver">
    <main class="academy">
        <header class="academy-header">
            <div>
                <p class="academy-kicker">Guía de formación</p>
                <h1>Conductor</h1>
            </div>
            <a class="academy-button academy-button--quiet" href="{{ route('driver.quick') }}">Volver a DECA</a>
        </header>
        <section class="academy-panel">
            <h2>Carga, entrega e incidencias</h2>
            <ol>
                @foreach (AppServicesTrainingTrainingCurriculum::driverGuide() as $step)
                    <li>{{ $step }}</li>
                @endforeach
            </ol>
        </section>
    </main>
</body>
</html>
