@php
    $actor = auth()->user();
    $configured = \App\Http\Middleware\EnsureClientPortalSelfService::enabled()
        && \App\Http\Middleware\EnsureClientPortalSelfService::pilotMode();
    $granted = $client->portal_self_service_pilot_enabled;
    $canManage = $actor?->active && $actor->canAccessRole(\App\Models\Role::ADMINISTRACION)
        && ($actor->client_id === null || $actor->client_id === $client->id);
@endphp

@if ($canManage && ($configured || $granted))
    <section class="portal-panel" id="piloto-portal" aria-labelledby="piloto-portal-titulo">
        <h2 id="piloto-portal-titulo">Piloto de autoservicio</h2>
        <p>{{ $granted && $configured && $client->active ? 'Activo para este cliente.' : 'Desactivado para este cliente.' }}</p>
        <p class="helper-text">Incluye atención, avisos de entrada, Excel, devoluciones, informes y equipo. El portal clásico sigue disponible con sus permisos habituales.</p>
        @if ($granted || ($configured && $client->active))
            <form method="POST" action="{{ route('clients.portal-pilot.update', $client) }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="enabled" value="{{ $granted ? '0' : '1' }}">
                <div class="portal-form-actions">
                    @unless ($granted)
                        <div class="auth-field">
                            <label for="piloto-portal-clave">Contraseña actual</label>
                            <input id="piloto-portal-clave" name="current_password" type="password" autocomplete="current-password" required>
                            @error('current_password')
                                <small class="helper-text" role="alert">{{ $message }}</small>
                            @enderror
                        </div>
                    @endunless
                    <button class="portal-button" type="submit">{{ $granted ? 'Desactivar piloto' : 'Activar piloto' }}</button>
                </div>
            </form>
        @endif
    </section>
@endif
