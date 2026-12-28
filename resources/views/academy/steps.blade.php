<div class="academy-instructions">
    <section class="academy-note academy-note--process">
        <h2>Antes de empezar</h2>
        <ul>
            @foreach ($guide['requirements'] as $requirement)
                <li>{{ $requirement }}</li>
            @endforeach
        </ul>
    </section>

    <section class="academy-reference surface-card">
        <h2>Pasos</h2>
        <ol class="academy-steps">
            @foreach ($guide['steps'] as $step)
                <li>{{ $step }}</li>
            @endforeach
        </ol>
    </section>

    @isset($guide['image'])
        <figure class="academy-figure surface-card">
            <a href="{{ route($imageRoute, $guide['slug']) }}">
                <img src="{{ route($imageRoute, $guide['slug']) }}" alt="{{ $guide['image']['alt'] }}" loading="lazy">
                <span class="academy-link">Ver captura a tamaño completo</span>
            </a>
            <figcaption>{{ $guide['image']['caption'] }} · Laboratorio ficticio</figcaption>
        </figure>
    @endisset

    <section class="academy-note academy-note--success">
        <h2>Cómo comprobar el resultado</h2>
        <p>{{ $guide['result'] }}</p>
    </section>

    <section class="academy-note academy-note--review">
        <h2>Errores habituales</h2>
        <ul>
            @foreach ($guide['errors'] as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </section>
</div>
