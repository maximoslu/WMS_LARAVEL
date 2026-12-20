<?php

namespace App\Models;

use App\Enums\MerchandiseManagementMode;
use App\Enums\StockRotationPolicy;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'code',
        'delivery_address',
        'delivery_postal_code',
        'delivery_city',
        'delivery_province',
        'delivery_country',
        'active',
        'show_storage_occupancy_to_client',
        'show_stock_total_to_client',
        'send_order_preparation_pdf_to_client',
        'allow_order_line_required_units',
        'stock_rotation_policy',
        'allow_unit_stock_deficit',
        'merchandise_management_mode',
        'logistics_preparation',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'portal_self_service_pilot_enabled' => 'boolean',
            'allow_unit_stock_deficit' => 'boolean',
            'stock_rotation_policy' => StockRotationPolicy::class,
            'merchandise_management_mode' => MerchandiseManagementMode::class,
            'logistics_preparation' => 'array',
            'show_storage_occupancy_to_client' => 'boolean',
            'show_stock_total_to_client' => 'boolean',
            'send_order_preparation_pdf_to_client' => 'boolean',
            'allow_order_line_required_units' => 'boolean',
        ];
    }

    public function merchandiseManagementModeForSku(string $sku): MerchandiseManagementMode
    {
        if (filled($this->unit_managed_sku_prefix)
            && str_starts_with(mb_strtoupper($sku), mb_strtoupper($this->unit_managed_sku_prefix))) {
            return MerchandiseManagementMode::Units;
        }

        return $this->merchandise_management_mode ?? MerchandiseManagementMode::Pallets;
    }

    public function isCiAuto(): bool
    {
        return (int) $this->id === 4 && $this->code === 'TIAUTO';
    }

    public function allowsUnitStockDeficit(): bool
    {
        return $this->isCiAuto() && $this->allow_unit_stock_deficit;
    }

    public function requiresVehicleType(): bool
    {
        return strtoupper(trim((string) $this->code)) === 'TIAUTO';
    }

    public function deliveryRecipients(): HasMany
    {
        return $this->hasMany(ClientDeliveryRecipient::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }

    public function stockPallets(): HasMany
    {
        return $this->hasMany(StockPallet::class);
    }

    public function stockInventorySessions(): HasMany
    {
        return $this->hasMany(StockInventorySession::class);
    }

    public function warehouses(): HasMany
    {
        return $this->hasMany(Warehouse::class);
    }

    public function suppliers(): HasMany
    {
        return $this->hasMany(Supplier::class);
    }

    public function goodsReceipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function accessRequests(): HasMany
    {
        return $this->hasMany(AccessRequest::class);
    }

    public function merchandiseRequests(): HasMany
    {
        return $this->hasMany(MerchandiseRequest::class);
    }

    public function goodsDispatches(): HasMany
    {
        return $this->hasMany(GoodsDispatch::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function receiptEmailRecipients(): HasMany
    {
        return $this->hasMany(ClientReceiptEmailRecipient::class);
    }

    public function dispatchEmailRecipients(): HasMany
    {
        return $this->hasMany(ClientDispatchEmailRecipient::class);
    }

    public function preparationEmailRecipients(): HasMany
    {
        return $this->hasMany(ClientPreparationEmailRecipient::class);
    }

    public function stockAlertEmailRecipients(): HasMany
    {
        return $this->hasMany(ClientStockAlertEmailRecipient::class);
    }

    public function formattedDeliveryAddress(): string
    {
        $lines = collect([
            $this->delivery_address,
            trim(collect([
                $this->delivery_postal_code,
                $this->delivery_city,
                $this->delivery_province,
            ])->filter()->implode(' ')),
            $this->delivery_country,
        ])->filter(fn (?string $value) => filled($value));

        return $lines->implode(', ');
    }
}
