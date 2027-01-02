<?php

namespace App\Models;

use App\Models\Concerns\ImmutableLedgerRecord;
use App\Models\Concerns\NormalizesLotAttribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryMovement extends Model
{
    use ImmutableLedgerRecord;
    use NormalizesLotAttribute;

    public const UPDATED_AT = null;

    public const OPENING_BALANCE = 'opening_balance';

    public const RECEIPT = 'receipt';

    public const DISPATCH = 'dispatch';

    public const MANUAL_ADJUSTMENT = 'manual_adjustment';

    public const IMPORT = 'import';

    public const IMPORT_RETIREMENT = 'import_retirement';

    public const TRANSFER = 'transfer';

    public const LOCATION_CONSOLIDATION = 'location_consolidation';

    public const WAREHOUSE_CONSOLIDATION = 'warehouse_consolidation';

    public const BLOCK = 'block';

    public const UNBLOCK = 'unblock';

    public const CANCEL = 'cancel';

    public const REVERSAL = 'reversal';

    public const CORRECTION = 'correction';

    protected $guarded = [];

    public function originLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'from_location_id');
    }

    public function originWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'from_warehouse_id');
    }

    public function dispatchOriginLabel(bool $fullLocation): ?string
    {
        $warehouse = $this->originWarehouse ?? $this->originLocation?->warehouse;
        if ($warehouse?->client_id !== null && (int) $warehouse->client_id !== (int) $this->client_id) {
            return null;
        }

        if ($this->originLocation !== null) {
            return $fullLocation ? $this->originLocation->fullDisplayLabel() : $this->originLocation->displayLabel();
        }

        return $this->from_location_id === null && $warehouse !== null && $this->source === 'live'
            ? ($warehouse->name ?: $warehouse->code).' · SIN UBICAR'
            : null;
    }

    protected function casts(): array
    {
        return [
            'peaks_before' => 'array',
            'peaks_delta' => 'array',
            'peaks_after' => 'array',
            'metadata' => 'array',
            'warehouse_pallets_before' => 'decimal:2',
            'warehouse_pallets_delta' => 'decimal:2',
            'warehouse_pallets_after' => 'decimal:2',
            'effective_at' => 'datetime',
            'recorded_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public static function types(): array
    {
        return [
            self::OPENING_BALANCE,
            self::RECEIPT,
            self::DISPATCH,
            self::MANUAL_ADJUSTMENT,
            self::IMPORT,
            self::IMPORT_RETIREMENT,
            self::TRANSFER,
            self::LOCATION_CONSOLIDATION,
            self::WAREHOUSE_CONSOLIDATION,
            self::BLOCK,
            self::UNBLOCK,
            self::CANCEL,
            self::REVERSAL,
            self::CORRECTION,
        ];
    }
}
