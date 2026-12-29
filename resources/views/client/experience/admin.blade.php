@extends('layouts.dashboard')

@section('title', 'Gestionar MAXIMO Experience | MAXIMO WMS')
@section('topbar_title', 'Gestionar MAXIMO Experience')

@section('content')
    <div class="client-portal">
        <section class="portal-hero" aria-labelledby="experience-admin-title">
            <div>
                <h1 id="experience-admin-title">Gestionar MAXIMO Experience</h1>
                <p>Administra el contenido y el reconocimiento del portal cliente.</p>
            </div>
            <div class="portal-hero-actions">
                @if ($canManageContent)
                    <a class="portal-button portal-button--light" href="{{ route('client-experience.content.index') }}">Reflexiones y eslóganes</a>
                @endif
                @if ($settings && Route::has('client-experience.admin.academy.index'))
                    <a class="portal-button portal-button--outline" href="{{ route('client-experience.admin.academy.index') }}">Formación y retos</a>
                @endif
            </div>
        </section>

        @if (session('status'))<p class="alert alert-success" role="status">{{ session('status') }}</p>@endif
        @if ($errors->any())
            <div class="alert alert-error" role="alert">
                <p>Revisa los valores antes de guardar.</p>
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        @if ($settings)
            @php
                $labels = [
                    'profile_completed' => 'Completar perfil', 'first_correct_order' => 'Primer pedido correcto',
                    'correct_order' => 'Gestión de un pedido', 'module_completed' => 'Completar formación',
                    'assessment_passed' => 'Superar evaluación', 'first_import' => 'Primera importación desde Excel',
                    'challenge_completed' => 'Completar un reto', 'constructive_suggestion' => 'Sugerencia constructiva',
                ];
                $icons = ['academy' => 'Academia', 'profile' => 'Perfil', 'orders' => 'Pedidos', 'stock' => 'Stock', 'operations' => 'Operaciones', 'module' => 'Reconocimiento'];
                $value = function (string $key, mixed $default) use ($errors): mixed {
                    $candidate = $errors->has('revision') ? $default : old($key, $default);
                    return is_scalar($candidate) || $candidate === null ? $candidate : $default;
                };
            @endphp
            @include('client.experience.admin-statistics')

            <form method="POST" action="{{ route('client-experience.admin.update') }}" class="portal-panel portal-form" aria-labelledby="experience-config-title">
                @csrf
                @method('PUT')
                <input type="hidden" name="revision" value="{{ \App\Services\ClientExperience\ExperienceProgressConfiguration::revision($settings) }}">
                <header class="portal-panel-head"><h2 id="experience-config-title">Reconocimiento</h2></header>
                <input type="hidden" name="enabled" value="0">
                <label class="portal-choice"><input type="checkbox" name="enabled" value="1" @checked($value('enabled', $settings['enabled']))> Activar reconocimiento</label>

                <details open>
                    <summary>Puntuaciones</summary>
                    <p class="experience-muted">El valor cero desactiva la acción. Los puntos ya concedidos conservan su importe.</p>
                    <div class="experience-welcome-grid">
                        @foreach ($settings['scores'] as $action => $points)
                            <label>{{ $labels[$action] ?? $action }}
                                <input name="scores[{{ $action }}]" type="number" min="0" max="1000" required value="{{ $value('scores.'.$action, $points) }}">
                            </label>
                        @endforeach
                    </div>
                </details>

                <details>
                    <summary>Niveles</summary>
                    <div class="experience-welcome-grid">
                        @foreach ($settings['levels'] as $i => $level)
                            <fieldset class="experience-tile">
                                <legend>{{ $level['label'] }}</legend>
                                <input name="levels[{{ $i }}][key]" type="hidden" value="{{ $level['key'] }}">
                                <label>Nombre <input name="levels[{{ $i }}][label]" maxlength="60" required value="{{ $value('levels.'.$i.'.label', $level['label']) }}"></label>
                                <label>Puntos mínimos <input name="levels[{{ $i }}][minimum]" type="number" min="0" max="1000000" required value="{{ $value('levels.'.$i.'.minimum', $level['minimum']) }}"></label>
                                <label>Icono
                                    <select name="levels[{{ $i }}][icon]">
                                        @foreach ([$level['icon'] => $icons[$level['icon']] ?? $level['icon']] + $icons as $key => $label)
                                            <option value="{{ $key }}" @selected($key === $value('levels.'.$i.'.icon', $level['icon']))>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            </fieldset>
                        @endforeach
                    </div>
                </details>

                <details>
                    <summary>Logros</summary>
                    <p class="experience-muted">Desactiva un logro para cerrar su concesión. Las personas que ya lo obtuvieron conservan su reconocimiento.</p>
                    <div class="experience-welcome-grid">
                        @foreach ($settings['achievements'] as $i => $achievement)
                            @include('client.experience.admin-achievement', ['prefix' => 'achievements['.$i.']', 'keyPrefix' => 'achievements.'.$i, 'row' => $achievement, 'isNew' => false])
                        @endforeach
                        @include('client.experience.admin-achievement', ['prefix' => 'new_achievement', 'keyPrefix' => 'new_achievement', 'row' => [], 'isNew' => true])
                    </div>
                </details>
                <div class="portal-form-actions"><button class="button-primary" type="submit">Guardar configuración</button></div>
            </form>
        @endif
    </div>
@endsection
