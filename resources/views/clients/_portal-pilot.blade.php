<section class="surface-card item-form-card entity-form compact-card" id="piloto-portal" aria-labelledby="piloto-portal-titulo">
    <div class="item-form-header">
        <div class="app-copy">
            <h2 class="ops-page-title page-title-compact" id="piloto-portal-titulo">Piloto de autoservicio</h2>
            <p>{{ $pilotGranted && $pilotConfigured && $client->active ? 'Activo para este cliente.' : 'Desactivado para este cliente.' }}</p>
            <p>Incluye atención, avisos de entrada, Excel, informes y equipo. La mercancía devuelta se tramita mediante el circuito habitual de Entradas. El portal clásico sigue disponible con sus permisos habituales.</p>
        </div>
    </div>

    @if ($pilotGranted || ($pilotConfigured && $client->active))
        <form class="item-form" method="POST" action="{{ route('clients.portal-pilot.update', $client) }}">
            @csrf
            @method('PATCH')
            <input type="hidden" name="enabled" value="{{ $pilotGranted ? '0' : '1' }}">
            @unless ($pilotGranted)
                <div class="item-form-grid">
                    <label class="auth-field" for="piloto-portal-clave">
                        <span>Contraseña actual</span>
                        <input class="auth-input" id="piloto-portal-clave" name="current_password" type="password" autocomplete="current-password" required>
                        @error('current_password')
                            <small class="form-error" role="alert">{{ $message }}</small>
                        @enderror
                    </label>
                </div>
            @endunless
            <div class="item-form-actions action-buttons">
                <button class="button-primary compact-button btn-compact" type="submit">{{ $pilotGranted ? 'Desactivar piloto' : 'Activar piloto' }}</button>
            </div>
        </form>
    @endif
</section>
