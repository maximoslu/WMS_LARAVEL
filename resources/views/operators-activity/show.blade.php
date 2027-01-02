@extends('layouts.dashboard')

@section('title', 'Detalle de actividad | MAXIMO WMS')
@section('topbar_title', 'Detalle de actividad')

@section('content')
    <x-breadcrumbs :items="[['label' => 'Control de actividad de operarios', 'href' => route('operators.activity.index')], ['label' => 'Detalle']]" />

    @php
        $date = \Illuminate\Support\Carbon::parse($activity->happened_at, 'UTC')->tz('Europe/Madrid');
        $actor = $activity->actor_name ?: ($activity->actor_id ? 'Usuario #'.$activity->actor_id : (in_array($activity->channel, ['system', 'scheduler', 'queue'], true) ? 'Sistema' : 'Sin actor registrado'));
    @endphp
    <section class="surface-card compact-card">
        <h2>{{ $category }}</h2>
        <dl>
            <dt>Actor</dt><dd>{{ $actor }}{{ $activity->actor_id ? ' · ID '.$activity->actor_id : '' }}</dd>
            <dt>Fecha y hora</dt><dd><time datetime="{{ $date->toIso8601String() }}">{{ $date->format('d/m/Y H:i:s') }} Madrid</time></dd>
            @if ($client)
                <dt>Cliente</dt><dd>{{ $client }}</dd>
            @endif
            @if ($warehouses)
                <dt>Nave</dt><dd>{{ $warehouses }}</dd>
            @endif
            @if ($activity->order_code || $activity->document)
                <dt>Pedido o entrada</dt><dd>{{ collect([$activity->order_code, $activity->document])->filter()->unique()->implode(' · ') }}</dd>
            @endif
            <dt>Resultado</dt><dd>{{ $activity->category === 'relocation' ? 'Mercancía reubicada' : $activity->description }}</dd>
        </dl>
    </section>
    @foreach ($details as $title => $values)
        @if ($values !== [])
            <section class="surface-card compact-card">
                <h3>{{ $title }}</h3>
                <ul>
                    @foreach ($values as $label => $value)
                        <li>@if (is_string($label))<strong>{{ $label }}</strong> · @endif{{ is_bool($value) ? ($value ? 'Sí' : 'No') : $value }}</li>
                    @endforeach
                </ul>
            </section>
        @endif
    @endforeach
@endsection
