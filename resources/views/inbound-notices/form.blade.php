@extends('layouts.dashboard')

@section('title', ($notice ? 'Editar aviso' : 'Nuevo aviso').' | MAXIMO WMS')
@section('topbar_title', $notice ? 'Editar aviso' : 'Nuevo aviso')

@section('content')
    <x-breadcrumbs :items="[['label' => 'Avisos de entrada', 'href' => route('inbound-notices.index')], ['label' => $notice ? $notice->referenceCode() : 'Nuevo aviso']]" />
    <div class="wms-list-page">
        @if ($errors->any())
            <ul class="surface-card compact-card p-4 sm:p-5" role="alert">
                @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        @endif
        @unless ($notice)
            <section class="surface-card compact-card p-4 sm:p-5">
                @if ($clients->isEmpty())
                    <p>Tu usuario necesita un ámbito de cliente y nave habilitado para preparar un aviso.</p>
                @else
                    <form method="GET" action="{{ route('inbound-notices.create') }}" class="flex flex-wrap items-end gap-3">
                        <label class="auth-field"><span>Cliente</span>
                            <select class="auth-input" name="client_id">
                                @foreach ($clients as $client)
                                    <option value="{{ $client->id }}" @selected($clientId === $client->id)>{{ $client->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button class="button-secondary compact-button" type="submit">Cargar catálogo</button>
                    </form>
                @endif
            </section>
        @endunless

        @if ($clientId && $warehouses->isNotEmpty())
            <form method="POST" action="{{ $notice ? route('inbound-notices.update', $notice) : route('inbound-notices.store') }}" class="surface-card compact-card space-y-4 p-4 sm:p-5">
                @csrf
                @if ($notice)
                    @method('PUT')
                @else
                    <input type="hidden" name="client_id" value="{{ $clientId }}">
                @endif

                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @if ($notice)
                        <p>{{ $notice->client->name }} · {{ $notice->warehouse->code }}</p>
                    @else
                        <label class="auth-field"><span>Nave</span>
                            <select class="auth-input" name="warehouse_id" required>
                                <option value="">Selecciona una nave</option>
                                @foreach ($warehouses as $warehouse)
                                    <option value="{{ $warehouse->id }}" @selected((int) old('warehouse_id') === $warehouse->id)>{{ $warehouse->code }} · {{ $warehouse->name }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                    <label class="auth-field"><span>Proveedor</span>
                        <select class="auth-input" name="supplier_id">
                            <option value="">Sin proveedor</option>
                            @foreach ($suppliers as $supplier)
                                <option value="{{ $supplier->id }}" @selected((int) old('supplier_id', $notice?->supplier_id) === $supplier->id)>{{ $supplier->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="auth-field"><span>Booking</span>
                        <select class="auth-input" name="booking_id">
                            <option value="">Sin booking</option>
                            @foreach ($bookings as $booking)
                                <option value="{{ $booking->id }}" @selected((int) old('booking_id', $notice?->booking_id) === $booking->id)>
                                    {{ $booking->referenceCode() }} · {{ $booking->warehouse?->code }} · {{ $booking->scheduledWindowLabel() }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <label class="auth-field"><span>Fecha prevista</span>
                        <input class="auth-input" name="expected_on" type="date" value="{{ old('expected_on', $notice?->expected_on?->toDateString()) }}">
                    </label>
                    @unless ($notice)
                        <label class="auth-field"><span>Origen externo</span>
                            <input class="auth-input" name="external_source" maxlength="80" aria-describedby="inbound-source-help" value="{{ old('external_source') }}">
                            <small id="inbound-source-help">Usa letras, números, puntos, guiones o guiones bajos, sin espacios.</small>
                        </label>
                        <label class="auth-field"><span>Identificador externo</span>
                            <input class="auth-input" name="external_id" maxlength="160" value="{{ old('external_id') }}">
                        </label>
                    @endunless
                </div>
                <label class="auth-field"><span>Notas</span>
                    <textarea class="auth-input" name="notes" rows="2" maxlength="2000">{{ old('notes', $notice?->notes) }}</textarea>
                </label>
                <fieldset class="space-y-3" data-inbound-lines>
                    <legend class="text-base font-semibold">Líneas esperadas</legend>
                    <div class="space-y-3" data-inbound-rows>
                        @foreach (collect(old('lines', $lines))->filter(fn ($line) => is_array($line))->values()->all() ?: [[]] as $index => $line)
                            @include('inbound-notices.line', ['index' => $index, 'line' => $line])
                        @endforeach
                    </div>
                    <template data-inbound-template>
                        @include('inbound-notices.line', ['index' => '__INDEX__', 'line' => []])
                    </template>
                    <button class="button-secondary compact-button" type="button" data-inbound-add>Añadir línea</button>
                </fieldset>
                <button type="submit" class="button-primary compact-button">{{ $notice ? 'Guardar cambios' : 'Crear aviso' }}</button>
            </form>
        @elseif ($clientId)
            <p class="surface-card compact-card p-4 sm:p-5">No hay una nave habilitada para este cliente.</p>
        @endif
    </div>
@endsection
