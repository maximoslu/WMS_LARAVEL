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
