@extends('layouts.dashboard')

@section('title', 'Nueva devolución | MAXIMO WMS')
@section('topbar_title', 'DEVOLUCIONES')

@section('content')
    <x-breadcrumbs :items="[['label' => 'Devoluciones', 'href' => route('returns.index')], ['label' => 'Nueva devolución']]" />
    <div class="wms-list-page">
        @if ($errors->any()) <p class="alert alert-error" role="alert">{{ $errors->first() }}</p> @endif
        <section class="surface-card p-4">
            <h2 class="text-xl font-semibold">Abrir expediente de devolución</h2>
            <form method="post" action="{{ route('returns.store') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 mt-4">
                @csrf
                @include('returns.key')
                <label class="auth-field"><span>Origen</span><select name="kind" class="auth-input">
                    <option value="announced">Avisada</option>
                    <option value="unannounced" @selected(old('kind') === 'unannounced')>Recibida sin aviso</option>
                </select></label>
                <label class="auth-field"><span>Cliente</span><select name="client_id" class="auth-input">
                    <option value="">Propietario desconocido</option>
                    @foreach ($clients as $client)<option value="{{ $client->id }}" @selected((int) old('client_id') === $client->id)>{{ $client->name }}</option>@endforeach
                </select></label>
                <label class="auth-field"><span>Nave de recepción</span><select name="warehouse_id" class="auth-input" required>
                    <option value="">Selecciona nave</option>
                    @foreach ($warehouses as $warehouse)<option value="{{ $warehouse->id }}" @selected((int) old('warehouse_id') === $warehouse->id)>{{ $warehouse->name }}</option>@endforeach
                </select></label>
                <label class="auth-field"><span>ID de expedición original</span>
                    <input type="number" min="1" name="dispatch_id" list="return-dispatches" value="{{ old('dispatch_id', request('dispatch_id')) }}" class="auth-input">
                    <datalist id="return-dispatches">@foreach ($dispatches as $dispatch)<option value="{{ $dispatch->id }}">{{ $dispatch->dispatchNumber() }}</option>@endforeach</datalist>
                </label>
                <label class="auth-field"><span>Referencia externa</span><input name="external_reference" maxlength="120" value="{{ old('external_reference') }}" class="auth-input"></label>
                <label class="auth-field"><span>Motivo</span><input name="reason" maxlength="1000" value="{{ old('reason') }}" class="auth-input" required></label>
                <label class="flex gap-2 items-center sm:col-span-2"><input type="checkbox" name="requires_client_decision" value="1" @checked(old('requires_client_decision'))><span>Exigir conformidad del cliente antes de reincorporar</span></label>
                <div class="sm:col-span-2 lg:col-span-3"><button class="button-primary">Abrir expediente</button></div>
            </form>
            <p class="wms-list-subtitle mt-3">Los retornos sin propietario identificado quedan bajo custodia de una nave compartida hasta identificar la expedición.</p>
        </section>
    </div>
@endsection
