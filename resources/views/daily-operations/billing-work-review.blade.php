<form class="billing-review-form" method="post" action="{{ route('logistics-billing.work.approve', $workId) }}">
    @csrf
    @include('daily-operations.billing-scope')
    @if (!empty($returnToIncidents))
        <input type="hidden" name="return_to_incidents" value="1">
    @endif
    <label>Cantidad ejecutada {{ isset($workUnit) ? '('.$workUnit.')' : 'en la unidad del servicio' }}
        <input name="quantity" inputmode="decimal" maxlength="12" required>
    </label>
    <label>Evidencia o parte de ejecución <textarea name="evidence" maxlength="1000" required></textarea></label>
    <button>Revisar y registrar cargo</button>
</form>
