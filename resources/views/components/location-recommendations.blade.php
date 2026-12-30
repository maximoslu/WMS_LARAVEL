@props(['operation'])

<details class="wms-location-recommendations" data-location-recommendations="{{ $operation }}" data-endpoint="{{ route('locations.recommendations', absolute: false) }}">
    <summary>Sugerir ubicación</summary>
    <div class="wms-location-recommendations__controls">
        <label class="auth-field" hidden data-recommendation-warehouse-field>
            <span>Nave</span>
            <select class="auth-input" data-recommendation-warehouse></select>
        </label>
        <button type="button" class="button-secondary" data-recommendation-query>Consultar huecos</button>
    </div>
    <p class="helper-text" data-recommendation-status role="status">Consulta la capacidad disponible para esta carga.</p>
    <ul class="wms-location-recommendations__results" data-recommendation-results hidden></ul>
</details>
<p class="helper-text" data-capacity-warning role="status" hidden></p>
