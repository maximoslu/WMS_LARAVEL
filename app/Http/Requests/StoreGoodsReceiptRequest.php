<?php

namespace App\Http\Requests;

use App\Enums\MerchandiseManagementMode;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\Location;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\Locations\Eligibility\PalletCapacity;
use App\Services\Locations\LocationIntegrityService;
use App\Support\GoodsReceipts\GoodsReceiptDocumentRules;
use App\Support\OperatorAccess;
use App\Support\Stock\LotNormalizer;
use App\Support\Stock\StockBatchCalculator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

class StoreGoodsReceiptRequest extends FormRequest
{
    public const ACTION_CREATE_DRAFT = 'create_draft';

    public const ACTION_CREATE_AND_EXTRACT_AI = 'create_and_extract_ai';

    public function authorize(): bool
    {
        return $this->user()?->canAccessRole(Role::ALMACEN) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $clientId = $this->normalizeNullableInteger($this->input('client_id'));
        $client = $clientId === null ? null : Client::query()->find($clientId);
        $hasIncident = $this->boolean('has_incident');
        $submissionToken = $this->normalizeNullableText($this->input('submission_token'));

        if ($submissionToken !== null) {
            $submissionToken = Str::lower($submissionToken);
        } elseif ($this->isMethod('post')) {
            $submissionToken = (string) Str::uuid();
        }

        $lines = collect($this->input('lines', []))
            ->map(function (mixed $line) use ($client, $clientId): array {
                $line = is_array($line) ? $line : [];

                $itemId = $this->normalizeNullableInteger($line['item_id'] ?? null);
                $sku = $this->normalizeNullableUpper($line['sku'] ?? null);

                if ($itemId === null && $clientId !== null && $sku !== null) {
                    $existingItemId = Item::query()
                        ->where('client_id', $clientId)
                        ->where('sku', $sku)
                        ->value('id');

                    $itemId = $existingItemId !== null ? (int) $existingItemId : null;
                }

                $item = $itemId !== null ? Item::query()->find($itemId) : null;
                $description = $this->normalizeNullableText($line['description'] ?? null) ?? $item?->description;
                $quantityUnits = $this->normalizeInteger($line['quantity_units'] ?? 0);
                $declaredCapacity = $this->normalizeNullableInteger($line['units_per_pallet'] ?? null);
                $mode = $item?->effectiveMerchandiseManagementMode()
                    ?? $client?->merchandiseManagementModeForSku($sku ?? '');
                $catalogCapacity = (int) ($item?->units_per_pallet ?? 0);
                $unitsPerPallet = $declaredCapacity ?? ($catalogCapacity > 0 ? $catalogCapacity : null);
                $palletCount = $this->normalizeNullableInteger($line['pallet_count'] ?? null);
                $peaks = $this->normalizePeaks($line);
                $picoUnits = $this->validPeakTotal($peaks);
                $locationId = $this->normalizeNullableInteger($line['location_id'] ?? null);
                $unlocatedWarehouseId = $this->normalizeNullableInteger($line['unlocated_warehouse_id'] ?? null);
                $manualPicoUnitsProvided = collect($peaks)->contains(fn (mixed $value): bool => $value !== null && $value !== '');
                $manualPalletCountProvided = array_key_exists('pallet_count', $line)
                    && $line['pallet_count'] !== ''
                    && $line['pallet_count'] !== null
                    && (int) $line['pallet_count'] > 0;

                if ($mode === MerchandiseManagementMode::Units && ! $manualPalletCountProvided && ! $picoUnits) {
                    $unitsPerPallet = null;
                }

                if ($unitsPerPallet !== null && ($manualPalletCountProvided || $manualPicoUnitsProvided)) {
                    $computedTotal = ((int) ($palletCount ?? 0) * $unitsPerPallet) + (int) ($picoUnits ?? 0);

                    if ($quantityUnits === 0 && $computedTotal > 0) {
                        $quantityUnits = $computedTotal;
                    }
                }

                if ($unitsPerPallet !== null && $quantityUnits > 0 && ! $manualPalletCountProvided && ! $manualPicoUnitsProvided) {
                    $palletCount = StockBatchCalculator::calculateFullPallets($quantityUnits, $unitsPerPallet);
                    $picoUnits = StockBatchCalculator::calculateRemainderPeak($quantityUnits, $unitsPerPallet);
                    $peaks['peak_1'] = $picoUnits > 0 ? $picoUnits : null;
                }

                $hasSubstantiveContent = $itemId !== null
                    || $sku !== null
                    || $description !== null
                    || $quantityUnits > 0
                    || $unitsPerPallet !== null
                    || ($palletCount ?? 0) > 0
                    || ($picoUnits ?? 0) > 0
                    || $manualPicoUnitsProvided
                    || $locationId !== null;

                return array_merge([
                    'item_id' => $itemId,
                    'sku' => $sku ?? $item?->sku,
                    'description' => $description,
                    'lot' => $hasSubstantiveContent ? LotNormalizer::normalize($line['lot'] ?? null) : null,
                    'quantity_units' => $quantityUnits,
                    'units_per_pallet' => $unitsPerPallet,
                    'pallet_count' => $palletCount ?? 0,
                    'physical_pallet_count' => $line['physical_pallet_count'] ?? null,
                    'observed_pallet_count' => $line['observed_pallet_count'] ?? null,
                    'pico_units' => ($picoUnits ?? 0) > 0 ? $picoUnits : null,
                    'location_id' => $locationId,
                    'unlocated_warehouse_id' => $unlocatedWarehouseId,
                    'expiry_date' => $line['expiry_date'] ?? null,
                    'expiry_unknown' => $line['expiry_unknown'] ?? null,
                    'best_before_date' => $line['best_before_date'] ?? null,
                    'best_before_unknown' => $line['best_before_unknown'] ?? null,
                    'serial_numbers' => $line['serial_numbers'] ?? null,
                ], $peaks);
            })
            ->filter(function (array $line): bool {
                return $line['item_id'] !== null
                    || $line['sku'] !== null
                    || $line['description'] !== null
                    || $line['quantity_units'] > 0
                    || $line['units_per_pallet'] !== null
                    || $line['pallet_count'] > 0
                    || ($line['pico_units'] ?? 0) > 0
                    || collect($line)->contains(fn (mixed $quantity, string $key): bool => str_starts_with($key, 'peak_') && filled($quantity))
                    || $line['location_id'] !== null
                    || $line['unlocated_warehouse_id'] !== null
                    || filled($line['observed_pallet_count']);
            })
            ->values()
            ->all();

        $this->merge([
            'submission_token' => $submissionToken,
            'action' => $this->normalizeAction($this->input('action')),
            'receipt_number' => $this->normalizeNullableUpper($this->input('receipt_number')),
            'external_document_number' => $this->normalizeNullableUpper($this->input('external_document_number')),
            'notes' => $this->normalizeNullableText($this->input('notes')),
            'has_incident' => $hasIncident,
            'incident_notes' => $hasIncident ? $this->normalizeNullableText($this->input('incident_notes')) : null,
            'camion_propio' => $this->boolean('camion_propio'),
            'lines' => $lines,
        ]);
    }

    public function rules(): array
    {
        $rules = [
            'submission_token' => [$this->isMethod('post') ? 'required' : 'nullable', 'uuid'],
            'action' => ['nullable', 'in:'.implode(',', [self::ACTION_CREATE_DRAFT, self::ACTION_CREATE_AND_EXTRACT_AI])],
            'client_id' => ['required', 'exists:clients,id'],
            'receipt_flow' => ['sometimes', 'boolean'],
            'receipt_step' => ['sometimes', 'integer', 'between:1,3'],
            'start_capture' => ['sometimes', 'boolean'],
            'interpret_after_save' => ['sometimes', 'boolean'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'receipt_number' => ['nullable', 'string', 'max:150'],
            'external_document_number' => ['nullable', 'string', 'max:150'],
            'received_at' => ['nullable', 'date'],
            'document_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'notes' => ['nullable', 'string'],
            'has_incident' => ['boolean'],
            'incident_notes' => ['nullable', 'string', 'max:2000'],
            'camion_propio' => ['boolean'],
            'confirm_after_save' => ['nullable', 'boolean'],
            'notify_on_confirmation' => ['sometimes', 'required', 'boolean'],
            'vehicle_type' => ['nullable', 'in:rigid,trailer'],
            'transport_mode' => [$this->has('transport_mode') && ! $this->isDraftSave() ? 'required' : 'nullable', 'in:monge,subcontracted,client,agency'],
            'transport' => ['sometimes', 'array:tractor_plate,trailer_plate,carrier_name,carrier_tax_id'],
            'transport.tractor_plate' => ['nullable', 'string', 'max:20'],
            'transport.trailer_plate' => ['nullable', 'string', 'max:20'],
            'transport.carrier_name' => ['nullable', 'string', 'max:180'],
            'transport.carrier_tax_id' => ['nullable', 'string', 'max:30'],
            'document' => GoodsReceiptDocumentRules::rules(),
            'lines' => $this->expectsAiCreationFlow() || $this->isDraftSave()
                ? ['present', 'array']
                : ['required', 'array', 'min:1'],
            'lines.*.item_id' => ['nullable', 'exists:items,id'],
            'lines.*.sku' => ['nullable', 'string', 'max:100'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.lot' => ['nullable', 'string', 'max:100'],
            'lines.*.quantity_units' => ['required', 'integer', 'min:0'],
            'lines.*.units_per_pallet' => ['nullable', 'integer', 'min:1'],
            'lines.*.pallet_count' => ['nullable', 'integer', 'min:0'],
            'lines.*.physical_pallet_count' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'lines.*.observed_pallet_count' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'lines.*.pico_units' => ['nullable', 'integer', 'min:0'],
            'lines.*.location_id' => ['nullable', 'exists:locations,id'],
            'lines.*.unlocated_warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'lines.*.expiry_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'lines.*.expiry_unknown' => ['nullable', 'boolean'],
            'lines.*.best_before_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'lines.*.best_before_unknown' => ['nullable', 'boolean'],
            'lines.*.serial_numbers' => ['nullable', 'string', 'max:120000'],
        ];

        foreach ($this->input('lines', []) as $index => $line) {
            foreach (array_keys($line) as $key) {
                if (str_starts_with($key, 'peak_')) {
                    $rules["lines.$index.$key"] = ['nullable', 'integer', 'min:1', 'max:2147483647'];
                }
            }
        }

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $draftSave = $this->isDraftSave();
            if (! $draftSave && $this->boolean('has_incident') && blank($this->input('incident_notes'))) {
                $validator->errors()->add('incident_notes', 'Describe brevemente la incidencia para poder comunicarla al cliente.');
            }

            $clientId = $this->integer('client_id');
            $client = Client::query()->find($clientId);
            abort_if($this->user()?->client_id !== null && (int) $this->user()->client_id !== $clientId, 403);
            $receipt = $this->route('goodsReceipt');
            if ($this->user()->isWarehouseOperator()) {
                abort_unless(OperatorAccess::clients($this->user())->where('allowed_scope.client_id', $clientId)->exists(), 403);
                if ($receipt instanceof GoodsReceipt) {
                    OperatorAccess::authorizeReceipt($this->user(), $receipt);
                    abort_unless((int) $receipt->client_id === $clientId, 403);
                }
            }
            if ($this->boolean('receipt_flow') && $receipt instanceof GoodsReceipt && (int) $receipt->client_id !== $clientId) {
                $validator->errors()->add('client_id', 'El cliente del borrador queda fijado al crearlo.');
            }
            $supplierId = $this->integer('supplier_id');

            if ($supplierId > 0) {
                $supplierClientId = Supplier::query()->whereKey($supplierId)->value('client_id');

                if ($supplierClientId !== null && (int) $supplierClientId !== $clientId) {
                    $validator->errors()->add('supplier_id', 'El proveedor debe ser global o pertenecer al mismo cliente que la entrada.');
                }
            }

            $locations = app(LocationIntegrityService::class);
            foreach ($this->input('lines', []) as $index => $line) {
                $itemId = (int) ($line['item_id'] ?? 0);
                $sku = trim((string) ($line['sku'] ?? ''));
                $description = trim((string) ($line['description'] ?? ''));
                $quantityUnits = (int) ($line['quantity_units'] ?? 0);
                $unitsPerPallet = isset($line['units_per_pallet']) ? (int) $line['units_per_pallet'] : null;
                $palletCount = (int) ($line['pallet_count'] ?? 0);
                $picoUnits = $this->validPeakTotal($this->normalizePeaks($line));
                $locationId = (int) ($line['location_id'] ?? 0);
                $unlocatedWarehouseId = (int) ($line['unlocated_warehouse_id'] ?? 0);
                if ($this->user()->isWarehouseOperator()) {
                    $warehouseId = $locationId > 0 ? (int) Location::query()->whereKey($locationId)->value('warehouse_id') : $unlocatedWarehouseId;
                    if ($warehouseId > 0) {
                        abort_unless(OperatorAccess::canUse($this->user(), $clientId, $warehouseId), 403);
                    } elseif (! $draftSave) {
                        $validator->errors()->add("lines.$index.location_id", 'Selecciona una ubicación o SIN UBICAR de una nave autorizada.');
                    }
                }

                if ($itemId > 0) {
                    $itemData = Item::query()
                        ->whereKey($itemId)
                        ->first(['client_id', 'active']);

                    if ((int) ($itemData?->client_id ?? 0) !== $clientId) {
                        $validator->errors()->add("lines.$index.item_id", 'El articulo debe pertenecer al mismo cliente que la entrada.');
                    }

                    if (! ($itemData?->active ?? false)) {
                        $validator->errors()->add("lines.$index.item_id", 'El articulo seleccionado no esta activo para nuevas entradas.');
                    }
                } elseif (! $draftSave) {
                    if ($sku === '') {
                        $validator->errors()->add("lines.$index.sku", 'Indica un SKU o selecciona un articulo existente.');
                    }

                    if ($description === '') {
                        $validator->errors()->add("lines.$index.description", 'Indica la descripcion para crear el articulo nuevo desde la entrada.');
                    }

                    if (($unitsPerPallet === null || $unitsPerPallet <= 0)
                        && ($client?->merchandiseManagementModeForSku($sku) ?? MerchandiseManagementMode::Pallets) === MerchandiseManagementMode::Pallets) {
                        $validator->errors()->add("lines.$index.units_per_pallet", 'Indica las unidades por pallet para crear el articulo nuevo desde la entrada.');
                    }
                }

                if (! $draftSave && $unitsPerPallet === null && ($palletCount > 0 || $picoUnits > 0)) {
                    $validator->errors()->add("lines.$index.units_per_pallet", 'Para informar pallets completos o pico, indica tambien las unidades por pallet.');
                }

                if (! $draftSave && $quantityUnits <= 0 && $palletCount <= 0 && $picoUnits <= 0) {
                    $validator->errors()->add("lines.$index.quantity_units", 'Indica la cantidad total, los pallets completos o algun pico para la linea.');
                }

                $computedTotal = ($palletCount * ($unitsPerPallet ?? 0)) + $picoUnits;
                if ($unitsPerPallet !== null && $quantityUnits > 0 && $computedTotal !== $quantityUnits) {
                    $validator->errors()->add("lines.$index.quantity_units", 'El total debe ser igual a los palés completos por las unidades por palé más la suma de los picos. Ajusta el total o la distribución.');
                }

                if (filled($line['physical_pallet_count'] ?? null)
                    && ($unitsPerPallet <= 0 || $quantityUnits <= 0 || $computedTotal !== $quantityUnits
                        || filled($line['observed_pallet_count'] ?? null)
                        || ! PalletCapacity::receiptSupportsMatch((int) $line['physical_pallet_count'], $palletCount, $picoUnits))) {
                    $validator->errors()->add("lines.$index.physical_pallet_count", $picoUnits > 0
                        ? 'Concilia la distribución y confirma los soportes contados. Deben cubrir los palés completos y al menos un soporte para los picos.'
                        : 'Concilia la distribución y confirma el recuento de los palés completos.');
                }

                if ($locationId > 0 && ! $locations->isLocationCompatibleWithClient($locationId, $clientId, forReceipt: true)) {
                    $validator->errors()->add("lines.$index.location_id", 'La ubicación debe pertenecer a un almacén compatible con el cliente seleccionado.');
                }
                if ($unlocatedWarehouseId > 0) {
                    $warehouse = Warehouse::query()->find($unlocatedWarehouseId);
                    if ($locationId > 0 || $warehouse === null || ! $locations->warehouseAcceptsReceiptsForClient($warehouse, $clientId)) {
                        $validator->errors()->add("lines.$index.unlocated_warehouse_id", 'Selecciona SIN UBICAR de una nave compatible y deja vacío el destino físico.');
                    }
                }
            }
        });
    }

    private function isDraftSave(): bool
    {
        $receipt = $this->route('goodsReceipt');

        return $this->boolean('receipt_flow') && ! $this->boolean('confirm_after_save')
            && (! $receipt instanceof GoodsReceipt || in_array($receipt->status, [GoodsReceipt::STATUS_DRAFT, GoodsReceipt::STATUS_PENDING_REVIEW], true));
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return GoodsReceiptDocumentRules::messages();
    }

    private function normalizeInteger(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private function normalizeNullableInteger(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (int) $value : null;
    }

    /** @return array<string, mixed> */
    private function normalizePeaks(array $line): array
    {
        $peaks = [];
        foreach ($line as $key => $value) {
            if (preg_match('/^peak_([1-9][0-9]{0,8})$/D', $key) && $value !== '' && $value !== null) {
                $peaks[$key] = $value;
            }
        }
        if ($peaks === [] && filled($line['pico_units'] ?? null)) {
            $peaks['peak_1'] = $line['pico_units'];
        }

        return $peaks;
    }

    /** @param array<string, mixed> $peaks */
    private function validPeakTotal(array $peaks): int
    {
        return collect($peaks)->sum(function (mixed $value): int {
            $validated = filter_var($value, FILTER_VALIDATE_INT);

            return $validated === false ? 0 : (int) $validated;
        });
    }

    private function normalizeNullableUpper(mixed $value): ?string
    {
        $normalized = trim((string) $value);

        return $normalized === '' ? null : mb_strtoupper($normalized);
    }

    private function normalizeNullableText(mixed $value): ?string
    {
        $normalized = trim((string) $value);

        return $normalized === '' ? null : $normalized;
    }

    public function expectsAiCreationFlow(): bool
    {
        return $this->input('action') === self::ACTION_CREATE_AND_EXTRACT_AI;
    }

    private function normalizeAction(mixed $value): string
    {
        $normalized = trim((string) $value);

        return in_array($normalized, [self::ACTION_CREATE_DRAFT, self::ACTION_CREATE_AND_EXTRACT_AI], true)
            ? $normalized
            : self::ACTION_CREATE_DRAFT;
    }
}
