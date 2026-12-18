@extends('layouts.dashboard')
@section('title', 'Estación de packing')
@section('content')
@include('packing.style')
<div class="pk">
    <header class="hero"><div><h1>Estación de packing</h1><p class="muted">Pedidos preparados, bultos y entrega a expedición</p></div></header>
    @if (session('packing_status')) <p class="notice" role="status">{{ session('packing_status') }}</p> @endif
    @if ($scope)
        <section class="card">
            <form method="get" class="scope">
                <label>Nave y cliente <select name="warehouse">@foreach($scopes as $option)<option value="{{ $option->id }}" @selected($scope->id === $option->id)>{{ $option->name }} · {{ $option->client_name }}</option>@endforeach</select></label>
                <button>Consultar</button>
            </form>
            @if(auth()->user()->canAccessRole(\App\Models\Role::ADMINISTRACION))
                <details><summary>Configurar operativa del cliente</summary>
                    <form method="post" action="{{ route('packing.configure', $scope->id) }}">
                        @csrf
                        <input type="hidden" name="enabled" value="0">
                        <label><input type="checkbox" name="enabled" value="1" @checked($profile?->enabled)> Estación habilitada</label>
                        <label>Instrucciones para nuevas preparaciones <textarea name="instructions" maxlength="4000" rows="3">{{ $profile?->instructions }}</textarea></label>
                        <button>Guardar configuración</button>
                    </form>
                </details>
            @endif
        </section>
        @unless($profile?->enabled)<p class="notice">Packing deshabilitado en este ámbito.</p>@endunless
        @if($recipients->isNotEmpty())
            <section class="card">
                <details>
                    <summary>Reglas de etiquetado por destinatario</summary>
                    <form method="post" action="{{ route('packing.recipients.configure', $scope->id) }}">
                        @csrf
                        <label>Destinatario <select name="recipient_id" required>
                            @foreach($recipients as $recipient)
                                @php
                                    $current = $recipientRules->get($recipient->id);
                                @endphp
                                <option value="{{ $recipient->id }}" @selected(old('recipient_id') == $recipient->id)>
                                    {{ $recipient->name }} · {{ $recipient->address }} @if($current) · {{ strtoupper(json_decode($current->rules, true)['channel']) }} @endif
                                </option>
                            @endforeach
                        </select></label>
                        <label>Circuito <select name="channel"><option value="b2b">B2B</option><option value="fba">FBA</option></select></label>
                        <label>Prefijo de la etiqueta acordada <input name="label_prefix" value="{{ old('label_prefix') }}" maxlength="32" required></label>
                        <fieldset><legend>Embalajes admitidos</legend>
                            @foreach(\App\Services\Stock\PackingStation::PACKAGING as $value => $name)
                                <label><input type="checkbox" name="packaging[]" value="{{ $value }}"> {{ $name }}</label>
                            @endforeach
                        </fieldset>
                        @foreach(['weight_g' => 'Peso máximo (g)', 'length_mm' => 'Largo máximo (mm)', 'width_mm' => 'Ancho máximo (mm)', 'height_mm' => 'Alto máximo (mm)'] as $name => $label)
                            <label>{{ $label }} <input name="maximum[{{ $name }}]" type="number" min="1" inputmode="numeric"></label>
                        @endforeach
                        <button>Guardar regla</button>
                    </form>
                </details>
                @if($errors->any()) <p class="notice" role="alert">{{ $errors->first() }}</p> @endif
            </section>
        @endif
        <section class="card">
            <h2>Cola de trabajo</h2>
            <ul class="rows">
                @forelse($jobs as $job)
                    <li class="entry"><div><h3>{{ $orders[$job->merchandise_request_id]->referenceCode() }}</h3><small>Preparación #{{ $job->id }} · {{ $job->created_at }}</small></div>
                    <span class="pill">{{ ['pending'=>'Pendiente de embalaje','packed'=>'Listo para entregar','handed'=>'Entregado'][$job->state] }}</span>
                    <a class="button" href="{{ route('packing.show', $job->id) }}">Abrir</a></li>
                @empty
                    <li><p>No hay preparaciones entregadas a packing en este ámbito.</p></li>
                @endforelse
            </ul>
            {{ $jobs->links() }}
        </section>
    @else
        <p class="notice">Tu usuario necesita un ámbito operativo habilitado.</p>
    @endif
</div>
@endsection
