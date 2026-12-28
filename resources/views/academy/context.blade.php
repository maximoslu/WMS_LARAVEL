@php($academyLinks = app(\App\Support\AcademyCatalog::class)->context($user, request()->route()?->getName()))

@if ($academyLinks !== [])
    <details class="academy-context">
        <summary><x-module-icon name="academy" /> Ayuda de esta pantalla</summary>
        <ul>
            @foreach ($academyLinks as $slug => $label)
                <li><a href="{{ route('academy.show', $slug) }}">{{ $label }}</a></li>
            @endforeach
        </ul>
    </details>
@endif
