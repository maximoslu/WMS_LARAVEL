<section class="academy-reference surface-card" aria-labelledby="academy-learning-steps">
    <h2 id="academy-learning-steps">Paso a paso</h2>
    <ol class="academy-steps">
        @foreach ($lesson['steps'] as $step)
            <li>{{ $step }}</li>
        @endforeach
    </ol>
</section>

@if (filled($lesson['editorial_example'] ?? null))
    <section class="academy-note academy-note--process surface-card" aria-labelledby="academy-editorial-example">
        <h2 id="academy-editorial-example">Ejemplo complementario</h2>
        <p>{{ $lesson['editorial_example'] }}</p>
    </section>
@endif

@if (isset($lesson['capture']) && is_file(public_path('g2-academy-clients/'.$lesson['capture'])))
    <figure class="academy-figure surface-card">
        <img src="{{ asset('g2-academy-clients/'.$lesson['capture']) }}" alt="Vista de {{ $lesson['title'] }} en el portal con una cuenta ficticia" loading="lazy" width="1200" height="750">
        <figcaption>{{ $lesson['title'] }} en el portal de pruebas.</figcaption>
    </figure>
@endif

@if ($lesson['faq'] !== [])
    <section class="academy-reference surface-card" aria-labelledby="academy-faq">
        <h2 id="academy-faq">Preguntas frecuentes</h2>
        @foreach ($lesson['faq'] as $question => $answer)
            <details><summary>{{ $question }}</summary><p>{{ $answer }}</p></details>
        @endforeach
    </section>
@endif
