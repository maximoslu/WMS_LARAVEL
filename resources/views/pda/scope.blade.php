<label>{{ $scopeLabel }}
    <select class="auth-input" data-pda-scope required>
        <option value="">Selecciona cliente y nave</option>
        @foreach ($scopes as $scope)
            <option value="{{ $scope->client_id }}:{{ $scope->warehouse_id }}"
                data-client="{{ $scope->client_id }}" data-warehouse="{{ $scope->warehouse_id }}">
                {{ $scope->client_name }} · {{ $scope->warehouse_name }}
            </option>
        @endforeach
    </select>
</label>
<input type="hidden" name="client_id">
<input type="hidden" name="warehouse_id">
