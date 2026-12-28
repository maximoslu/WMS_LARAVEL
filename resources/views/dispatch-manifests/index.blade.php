@extends('dispatch-manifests.layout')

@section('title', 'Expediciones y transporte | MAXIMO WMS')

@section('workbench')
    <header class="manifest-hero">
        <div>
            <p class="manifest-label">Operaciones / Salidas</p>
            <h1>Expediciones y transporte</h1>
            <p>Asigna salidas preparadas, verifica la carga y consulta el estado de cada expedición.</p>
        </div>
        <div>
            @if ($canViewAll)
                <a href="{{ route('dispatch-manifests.index', ['scope' => 'all']) }}" class="manifest-button manifest-button--light">Todos los clientes</a>
                <a href="{{ route('transport-vehicles.index') }}" class="manifest-button manifest-button--light">Vehículos</a>
            @endif
            <a href="{{ route('dispatches.index') }}" class="manifest-button manifest-button--light">Volver a Salidas</a>
        </div>
    </header>

    @if ($scopes->isEmpty())
        <p class="manifest-card">Solicita a Administración un ámbito de cliente y nave para operar con manifiestos.</p>
    @else
        <form class="manifest-card manifest-filters" method="GET" action="{{ route('dispatch-manifests.index') }}">
            <label for="manifest-scope">Cliente y nave</label>
            <select id="manifest-scope" name="scope">
                @foreach ($scopes as $choice)
                    <option value="{{ $choice['key'] }}" @selected($scope['key'] === $choice['key'])>{{ $choice['label'] }}</option>
                @endforeach
            </select>
            <label for="load-state">Estado de carga</label>
            <select id="load-state" name="carga">
                <option value="">Todas</option>
                @foreach (['pending' => 'Pendientes', 'loading' => 'En curso', 'complete' => 'Completadas'] as $value => $label)
                    <option value="{{ $value }}" @selected($load === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <button type="submit" class="manifest-button">Consultar</button>
        </form>

        @include('dispatch-manifests.documents')

        <div class="manifest-summary">
            <section class="manifest-card"><h2>Salidas en plazo</h2><p class="manifest-number">{{ $cutoffs['on_time'] }} / {{ $cutoffs['total'] }}</p></section>
            <section class="manifest-card"><h2>Expediciones retrasadas</h2><p class="manifest-number">{{ $cutoffs['delayed_count'] }}</p></section>
            <section class="manifest-card"><h2>Salidas en riesgo</h2><p class="manifest-number">{{ $cutoffs['risk_count'] }}</p><p>Próximos 60 minutos</p></section>
        </div>
        @if ($cutoffs['rows']->isNotEmpty())
            <section class="manifest-card">
                <h2>Pedidos y expediciones en riesgo</h2>
                <ul>
                    @foreach ($cutoffs['rows'] as $risk)
                        <li><a href="{{ route('dispatch-manifests.show', $risk->id) }}">{{ $risk->dispatch_number }} · {{ $risk->vehicle_plate }}</a>
                            @if ($risk->merchandise_request_id) · <a href="{{ route('dispatches.requests.show', $risk->merchandise_request_id) }}">Pedido</a>@endif
                            · {{ $risk->minutes_remaining > 0 ? $risk->minutes_remaining.' min para el corte' : 'Corte vencido' }}</li>
                    @endforeach
                </ul>
            </section>
        @endif
        <div class="manifest-grid">
            <section class="manifest-card">
                <h2>Expediciones pendientes</h2>
                <p class="manifest-muted">Preparadas y disponibles para asignar a un vehículo.</p>
                <div class="manifest-table-wrap ops-table-scroll">
                    <table class="manifest-table" aria-label="Expediciones pendientes">
                        <thead><tr><th>Salida</th><th>Preparadas</th><th>Estado</th></tr></thead>
                        <tbody>
                            @forelse ($pending as $dispatch)
                                <tr>
                                    <td><a href="{{ route('dispatches.show', $dispatch) }}">{{ $dispatch->dispatchNumber() }}</a></td>
                                    <td>{{ $dispatch->loadedUnitsCount() }} uds</td>
                                    <td><span class="manifest-pill">Pendiente de vehículo</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="3">No hay expediciones preparadas pendientes de asignar.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $pending->links() }}
            </section>

            <section class="manifest-card">
                <h2>Manifiestos por vehículo</h2>
                <div class="manifest-table-wrap ops-table-scroll">
                    <table class="manifest-table" aria-label="Manifiestos por vehículo">
                        <thead><tr><th>Vehículo / servicio</th><th>Corte local</th><th>Lecturas</th></tr></thead>
                        <tbody>
                            @forelse ($manifests as $reference)
                                <tr>
                                    <td><a href="{{ route('dispatch-manifests.show', $reference) }}">{{ $reference->vehicle_plate }}</a>
                                        <small>{{ $reference->transportService->service }} · {{ $reference->transportService->zone }}</small></td>
                                    <td>{{ $reference->cutoff_at->setTimezone($reference->transportService->timezone)->format('d/m/Y H:i') }}
                                        @if ($reference->pending_departure_count > 0 && $reference->cutoff_at->isPast())
                                            <small class="manifest-risk">Corte vencido</small>
                                        @elseif ($reference->pending_departure_count > 0 && $reference->cutoff_at->lte(now()->addHour()))
                                            <small class="manifest-risk">Corte en {{ (int) ceil(now()->diffInMinutes($reference->cutoff_at, false)) }} min</small>
                                        @endif
                                    </td>
                                    <td>{{ $reference->verified_count }} / {{ $reference->units_count }}
                                        <small>{{ $reference->signed_at ? 'Firmado' : 'Pendiente de firma' }}</small></td>
                                </tr>
                            @empty
                                <tr><td colspan="3">Todavía no hay manifiestos para este ámbito.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $manifests->links() }}
            </section>
        </div>

        @if (auth()->user()->canAccessRole(\App\Models\Role::ADMINISTRACION))
            <div class="manifest-grid">
                <section class="manifest-card">
                    <h2>Crear manifiesto</h2>
                    @if ($services->isEmpty())
                        <p class="manifest-muted">Configura primero un servicio para este cliente y nave.</p>
                    @else
                        <form class="manifest-form" method="POST" action="{{ route('dispatch-manifests.store') }}">
                            @csrf
                            <label>Servicio y zona
                                <select name="transport_service_id" data-manifest-service required>
                                    @foreach ($services as $service)
                                        <option value="{{ $service->id }}" data-mode="{{ $service->mode }}" @selected((int) old('transport_service_id') === $service->id)>
                                            {{ $service->service }} · {{ $service->zone }}
                                        </option>
                                    @endforeach
                                </select>
                            </label>
                            <label>Fecha de salida <input type="date" name="departure_date" value="{{ old('departure_date') }}" required></label>
                            <label>Vehículo
                                <select name="vehicle_type"><option value="rigid">Rígido</option><option value="trailer" @selected(old('vehicle_type') === 'trailer')>Tráiler</option></select>
                            </label>
                            <label>Matrícula del vehículo
                                <input name="vehicle_plate" value="{{ old('vehicle_plate') }}" maxlength="20" required>
                                <datalist id="manifest-monge-vehicles">
                                    @foreach (\App\Models\TransportVehicle::mongeOptions() as $plate => $type)
                                        <option value="{{ $plate }}" data-type="{{ $type }}">{{ \App\Support\VehicleType::label($type) }}</option>
                                    @endforeach
                                </datalist>
                            </label>
                            <label>Matrícula del semirremolque <input name="trailer_plate" value="{{ old('trailer_plate') }}" maxlength="20"></label>
                            <div><button class="manifest-button" type="submit">Crear manifiesto</button></div>
                        </form>
                    @endif
                </section>

                <section class="manifest-card">
                    <h2>Configuración de transporte</h2>
                    @foreach ($services as $service)
                        <p class="manifest-service"><strong>{{ $service->service }}</strong> · {{ $service->zone }}
                            <small>{{ $service->carrier_name ?? 'Transporte propio' }} · Corte {{ substr($service->cutoff_time, 0, 5) }} · {{ $service->timezone }}</small></p>
                    @endforeach
                    <form class="manifest-form" method="POST" action="{{ route('dispatch-manifests.services.store') }}">
                        @csrf
                        <input type="hidden" name="client_id" value="{{ $scope['client_id'] }}">
                        <input type="hidden" name="warehouse_id" value="{{ $scope['warehouse_id'] }}">
                        <label>Modalidad
                            <select name="mode">
                                @foreach (\App\Support\TransportMode::OPTIONS as $mode => $label)
                                    <option value="{{ $mode }}" @selected(old('mode') === $mode)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Agencia o transportista <input name="carrier_name" value="{{ old('carrier_name') }}" maxlength="120"></label>
                        <label>NIF de agencia o transportista <input name="carrier_tax_id" value="{{ old('carrier_tax_id') }}" maxlength="30"></label>
                        <label>Servicio <input name="service" value="{{ old('service') }}" maxlength="100" required></label>
                        <label>Zona de expedición <input name="zone" value="{{ old('zone') }}" maxlength="100" required></label>
                        <label>Hora de corte <input type="time" name="cutoff_time" value="{{ old('cutoff_time', '16:00') }}" required></label>
                        <label>Zona horaria <input name="timezone" value="{{ old('timezone', 'Europe/Madrid') }}" maxlength="64" required></label>
                        <fieldset class="manifest-days">
                            <legend>Días laborables</legend>
                            @foreach ([1 => 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'] as $day => $name)
                                <label><input type="checkbox" name="working_days[]" value="{{ $day }}" @checked(in_array($day, old('working_days', [1, 2, 3, 4, 5])))> {{ $name }}</label>
                            @endforeach
                        </fieldset>
                        <label class="manifest-span">Festivos del servicio <textarea name="holiday_dates" rows="2" placeholder="AAAA-MM-DD, separados por comas">{{ old('holiday_dates') }}</textarea></label>
                        <div><button class="manifest-button" type="submit">Guardar servicio</button></div>
                    </form>
                </section>
            </div>
        @endif
    @endif
@endsection
