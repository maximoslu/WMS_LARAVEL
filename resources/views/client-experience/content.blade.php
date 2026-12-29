@extends('layouts.dashboard')

@section('title', 'Contenido de MAXIMO Experience | MAXIMO WMS')
@section('topbar_title', 'MAXIMO Experience')

@section('content')
    <div class="grid gap-4">
        <header class="surface-card compact-card p-5">
            <h1 class="text-xl font-semibold">Contenido de MAXIMO Experience</h1>
            <nav aria-label="Gestión editorial" class="mt-3 flex flex-wrap gap-2">
                @foreach ($tabs as $name => $label)
                    <a class="{{ $tab === $name ? 'button-primary' : 'button-secondary' }}"
                        href="{{ route('client-experience.content.index', ['date' => $date->toDateString(), 'tab' => $name]) }}"
                        @if ($tab === $name) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        </header>

        @if (session('status'))
            <p class="alert alert-success" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div class="alert alert-error" role="alert">
                <ul class="list-disc pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($tab !== 'historial')
            <form method="GET" action="{{ route('client-experience.content.index') }}" class="surface-card compact-card flex flex-wrap items-end gap-3 p-5">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <label class="auth-field">
                    <span>Día de publicación</span>
                    <input type="date" name="date" class="auth-input" value="{{ $date->toDateString() }}" required>
                </label>
                <button type="submit" class="button-secondary">Consultar día</button>
            </form>
        @endif

        @if ($tab === 'vista-previa')
            <section class="surface-card compact-card grid gap-3 p-5" aria-labelledby="experience-preview-title">
                <h2 id="experience-preview-title" class="text-lg font-semibold">{{ $isDraft ? 'Vista previa de los cambios' : 'Contenido del día' }}</h2>
                <p>{{ $date->format('d/m/Y') }} · Hora de Madrid</p>
                <figure class="grid gap-3 rounded-lg border border-slate-200 p-4">
                    <img src="{{ asset('brand/maximo-logo-horizontal.png') }}" width="148" alt="Máximo Servicios Logísticos">
                    <blockquote class="text-lg [overflow-wrap:anywhere]">{{ $preview['reflection'] }}</blockquote>
                    <figcaption class="text-sm font-semibold">Máximo Servicios Logísticos</figcaption>
                </figure>
                <p class="[overflow-wrap:anywhere]"><strong>Eslogan del pie</strong> · {{ $preview['slogan'] }}</p>
                @if ($isDraft)
                    <p class="text-sm">La vista previa aún está sin guardar.</p>
                @endif
            </section>
        @endif

        @if ($tab === 'programacion' || $isDraft)
            <section class="surface-card compact-card p-5" aria-labelledby="experience-program-title">
                <h2 id="experience-program-title" class="mb-3 text-lg font-semibold">Programar el {{ $date->format('d/m/Y') }}</h2>
                @if ($date->gt($today))
                    <form method="POST" action="{{ route('client-experience.content.update') }}" class="grid gap-3">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="publication_date" value="{{ $date->toDateString() }}">
                        <input type="hidden" name="version" value="{{ $version }}">
                        <p id="experience-catalog-hint" class="text-sm">Los campos vacíos usan su texto del catálogo para ese día.</p>
                        <div class="auth-field">
                            <label for="experience-reflection">Reflexión</label>
                            <textarea id="experience-reflection" name="reflection" class="auth-input" rows="4" maxlength="320" aria-describedby="experience-catalog-hint">{{ $errors->has('version') ? ($fields['reflection'] ?? '') : old('reflection', $fields['reflection'] ?? '') }}</textarea>
                        </div>
                        <div class="auth-field">
                            <label for="experience-slogan">Eslogan</label>
                            <input id="experience-slogan" name="slogan" class="auth-input" type="text" maxlength="140" aria-describedby="experience-catalog-hint"
                                value="{{ $errors->has('version') ? ($fields['slogan'] ?? '') : old('slogan', $fields['slogan'] ?? '') }}">
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button type="submit" class="button-primary">Guardar programación</button>
                            <button type="submit" class="button-secondary" formaction="{{ route('client-experience.content.preview') }}">Previsualizar cambios</button>
                        </div>
                    </form>
                @else
                    <p>Este día ya ha comenzado. Selecciona una fecha futura para programar contenido.</p>
                @endif
            </section>
        @endif

        @if ($tab === 'programacion')
            <section class="surface-card compact-card p-5" aria-labelledby="experience-upcoming-title">
                <h2 id="experience-upcoming-title" class="mb-3 text-lg font-semibold">Próximos días con programación</h2>
                <ul class="grid gap-2">
                    @forelse ($upcoming as $entry)
                        <li>
                            <a class="underline" href="{{ route('client-experience.content.index', ['date' => $entry->publication_date]) }}">{{ \Illuminate\Support\Carbon::parse($entry->publication_date)->format('d/m/Y') }}</a>
                            <span> · {{ $entry->reflection ? 'Reflexión editorial' : 'Reflexión del catálogo' }}, {{ $entry->slogan ? 'eslogan editorial' : 'eslogan del catálogo' }}</span>
                        </li>
                    @empty
                        <li>El calendario usa el catálogo hasta que programes una fecha.</li>
                    @endforelse
                </ul>
            </section>
        @endif

        @if ($tab === 'historial')
            <section class="surface-card compact-card p-5" aria-labelledby="experience-history-title">
                <h2 id="experience-history-title" class="mb-3 text-lg font-semibold">Historial editorial</h2>
                <ul class="grid gap-3">
                    @forelse ($history as $revision)
                        <li class="grid gap-2 rounded-lg border border-slate-200 p-3 [overflow-wrap:anywhere]">
                            <strong>{{ $revision->user_name }} · {{ $revision->occurred_at?->setTimezone(\App\Services\ClientExperience\CorporateContent::TIMEZONE)->format('d/m/Y H:i') }} Madrid</strong>
                            <p>Día programado {{ $revision->metadata['publication_date'] }} · Versión {{ $revision->metadata['version'] }}</p>
                            <details>
                                <summary>Ver cambios</summary>
                                <dl class="mt-2 grid gap-2 sm:grid-cols-2">
                                    @foreach (['reflection' => 'Reflexión', 'slogan' => 'Eslogan'] as $field => $label)
                                        <div>
                                            <dt class="font-semibold">{{ $label }} anterior</dt>
                                            <dd>{{ $revision->old_values[$field] ?? 'Catálogo' }}</dd>
                                        </div>
                                        <div>
                                            <dt class="font-semibold">{{ $label }} programado</dt>
                                            <dd>{{ $revision->new_values[$field] ?? 'Catálogo' }}</dd>
                                        </div>
                                    @endforeach
                                </dl>
                            </details>
                        </li>
                    @empty
                        <li>Aún no hay cambios editoriales.</li>
                    @endforelse
                </ul>
                <div class="mt-3">{{ $history->links() }}</div>
            </section>
        @endif
    </div>
@endsection
