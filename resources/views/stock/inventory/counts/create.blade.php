@extends('layouts.dashboard')

@section('title', 'Programar recuentos | MAXIMO WMS')
@section('topbar_title', 'RECUENTOS FÍSICOS')

@section('content')
    <x-breadcrumbs :items="[['label' => 'Recuentos físicos', 'href' => route('stock.counts.index')], ['label' => 'Creación y programación']]" />
    <div class="wms-list-page">
        @if (session('status')) <p class="alert alert-success" role="status">{{ session('status') }}</p> @endif
        @if ($errors->any()) <p class="alert alert-error" role="alert">{{ $errors->first() }}</p> @endif
        <section class="surface-card compact-card p-4">
            <h2 class="text-xl font-semibold">Nuevo recuento</h2>
            <p class="wms-list-subtitle">Asigna dos operarios. El segundo interviene si la primera lectura difiere del stock registrado.</p>
            <form method="post" action="{{ route('stock.counts.store') }}" data-inventory-scope class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 mt-4">
                @csrf
                <input type="hidden" name="operation_key" value="{{ old('operation_key', (string) \Illuminate\Support\Str::uuid()) }}">
                @include('stock.inventory.counts.scope')
                <label class="form-field flex flex-col gap-1"><span>Motivo del recuento</span>
                    <select class="auth-input" name="origin" required>
                        <option value="manual">Inventario de zona</option>
                        <option value="shortage" @selected(old('origin') === 'shortage')>Faltante comunicado</option>
                    </select>
                </label>
                <div data-shortage-fields class="sm:col-span-2 lg:col-span-3" @if (old('origin') !== 'shortage') hidden @endif>
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <label class="form-field flex flex-col gap-1"><span>Ubicación del faltante</span><input class="auth-input" name="location_code" maxlength="100" value="{{ old('location_code') }}"></label>
                        <label class="form-field flex flex-col gap-1"><span>SKU</span><input class="auth-input" name="sku" maxlength="150" value="{{ old('sku') }}"></label>
                        <label class="form-field flex flex-col gap-1"><span>Referencia del parte o incidencia</span><input class="auth-input" name="shortage_reference" maxlength="240" value="{{ old('shortage_reference') }}"></label>
                    </div>
                </div>
                <div class="sm:col-span-2 lg:col-span-3"><button class="button-primary">Crear y asignar recuento</button></div>
            </form>
        </section>

        <section class="surface-card compact-card p-4">
            <h2 class="text-xl font-semibold">Programación cíclica por zona y clase ABC</h2>
            <form method="post" action="{{ route('stock.counts.schedule') }}" data-inventory-scope class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 mt-4">
                @csrf
                @include('stock.inventory.counts.scope')
                <label class="form-field flex flex-col gap-1"><span>Clase ABC</span>
                    <select class="auth-input" name="abc" required>
                        @foreach (['A', 'B', 'C'] as $class) <option @selected(old('abc') === $class)>{{ $class }}</option> @endforeach
                    </select>
                </label>
                <label class="form-field flex flex-col gap-1"><span>Primera fecha</span><input class="auth-input" type="date" name="next_date" min="{{ today()->toDateString() }}" value="{{ old('next_date', today()->toDateString()) }}" required></label>
                <label class="form-field flex flex-col gap-1"><span>Intervalo en días</span><input class="auth-input" type="number" name="interval_days" min="1" max="365" value="{{ old('interval_days', 30) }}" required></label>
                <div class="sm:col-span-2 lg:col-span-3"><button class="button-primary">Guardar regla cíclica</button></div>
            </form>
            @if ($schedules->isNotEmpty())
                <div class="overflow-x-auto mt-5">
                    <table class="data-table table-compact w-full">
                        <thead><tr><th>Alcance</th><th>Próxima fecha</th><th>Resultado</th><th>Estado</th></tr></thead>
                        <tbody>
                            @foreach ($schedules as $schedule)
                                <tr>
                                    <td>{{ $clients->find($schedule->scope['client_id'])?->name }} · {{ $warehouses->find($schedule->scope['warehouse_id'])?->name }} · {{ $schedule->scope['zone'] }} · {{ $schedule->scope['abc'] }}</td>
                                    <td>{{ $schedule->next_date->format('d/m/Y') }} · cada {{ $schedule->interval_days }} días</td>
                                    <td>{{ $schedule->last_result ?? 'Pendiente de ejecución' }}</td>
                                    <td>
                                        <form method="post" action="{{ route('stock.counts.toggle-schedule', $schedule) }}">
                                            @csrf @method('PATCH')
                                            <button class="button-secondary" name="active" value="{{ $schedule->active ? '0' : '1' }}">{{ $schedule->active ? 'Pausar' : 'Reactivar' }}</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $schedules->links() }}
            @endif
        </section>

        <section class="surface-card compact-card p-4">
            <h2 class="text-xl font-semibold">Clasificar artículo para recuentos cíclicos</h2>
            <form method="post" action="{{ route('stock.counts.classify') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 mt-4">
                @csrf
                <label class="form-field flex flex-col gap-1"><span>Cliente</span>
                    <select class="auth-input" name="client_id" required>
                        <option value="">Elegir cliente</option>
                        @foreach ($clients as $client) <option value="{{ $client->id }}">{{ $client->name }}</option> @endforeach
                    </select>
                </label>
                <label class="form-field flex flex-col gap-1"><span>SKU</span><input class="auth-input" name="sku" maxlength="150" required></label>
                <label class="form-field flex flex-col gap-1"><span>Clase ABC</span>
                    <select class="auth-input" name="abc">
                        @foreach (['A', 'B', 'C'] as $class) <option>{{ $class }}</option> @endforeach
                        <option value="">Sin clasificar</option>
                    </select>
                </label>
                <div class="sm:col-span-2 lg:col-span-3"><button class="button-secondary">Guardar clasificación</button></div>
            </form>
        </section>
    </div>
    <script>
        for (const form of document.querySelectorAll('[data-inventory-scope]')) {
            const { client_id: client, warehouse_id: warehouse, zone, origin } = form.elements;
            function updateScope() {
                for (const option of warehouse.options) {
                    option.disabled = option.hidden = Boolean(option.dataset.owner && option.dataset.owner !== client.value);
                }
                if (warehouse.selectedOptions[0]?.disabled) warehouse.value = '';
                for (const option of zone.options) {
                    option.disabled = option.hidden = Boolean(option.dataset.warehouse && option.dataset.warehouse !== warehouse.value);
                }
                if (zone.selectedOptions[0]?.disabled) zone.value = '';
            }
            client.addEventListener('change', updateScope);
            warehouse.addEventListener('change', updateScope);
            updateScope();
            if (origin) {
                const details = form.querySelector('[data-shortage-fields]');
                function updateOrigin() {
                    details.hidden = origin.value !== 'shortage';
                    for (const field of details.querySelectorAll('input')) field.required = !details.hidden;
                }
                origin.addEventListener('change', updateOrigin);
                updateOrigin();
            }
        }
    </script>
@endsection
