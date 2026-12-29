@extends('layouts.dashboard')

@section('title', 'Edición de MAXIMO Academy | MAXIMO WMS')
@section('topbar_title', 'Edición de MAXIMO Academy')

@section('content')
    <div class="academy">
        <header class="academy-header surface-card"><h1>Academia para clientes</h1></header>
        <section class="surface-card academy-reference" aria-label="Publicación y progreso por módulo">
            <div class="overflow-x-auto">
                <table class="data-table w-full">
                    <thead><tr><th>Módulo</th><th>Publicación</th><th>Evaluaciones superadas</th><th>Retos superados</th></tr></thead>
                    <tbody>
                        @foreach ($modules as $slug => $lesson)
                            @php($edition = $editions->get($slug))
                            <tr>
                                <th scope="row"><a class="academy-link" href="{{ route('client-experience.admin.academy.edit', $slug) }}">{{ $lesson['title'] }}</a></th>
                                <td>
                                    @if ($edition && ! $edition->published)
                                        Oculto
                                    @elseif ($edition?->publish_at?->isFuture())
                                        Programado para {{ $edition->publish_at->timezone('Europe/Madrid')->format('d/m/Y H:i') }}
                                    @else
                                        Publicado
                                    @endif
                                </td>
                                <td>{{ $counts->get($slug)?->evaluations ?? 0 }}</td>
                                <td>{{ isset($lesson['challenge']) ? ($counts->get($slug)?->challenges ?? 0) : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection
