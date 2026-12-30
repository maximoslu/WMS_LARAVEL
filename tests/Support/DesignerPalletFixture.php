<?php

namespace Tests\Support;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\User;
use App\Models\Warehouse;

final class DesignerPalletFixture
{
    public static function lane(): array
    {
        $client = Client::factory()->create();
        $warehouse = Warehouse::factory()->for($client)->create();
        $lane = Location::factory()->for($warehouse)->create(['code' => 'N23-CALLE-1']);
        $item = Item::factory()->for($client)->create(['units_per_pallet' => 10]);
        $actor = User::factory()->create();
        $accredited = fn (mixed $value): array => ['status' => 'accredited', 'value' => $value];
        LocationCapacitySetting::query()->create(['location_id' => $lane->id, 'version' => 1, 'facts' => [
            'logistic_units' => $accredited(24) + ['source' => 'designer', 'date' => now()->toDateString()],
            'type' => $accredited('calle'), 'use' => $accredited('available'), 'families' => $accredited(['*']),
            ...array_fill_keys(['product_units', 'weight_g', 'volume_cm3', 'dimensions'], ['status' => 'not_applicable']),
        ]]);

        return [$lane, $item, $actor];
    }

    public static function receipt(Location $location, Item $item, int $pallets, string $lot = 'LOT-1', bool $counted = true): GoodsReceipt
    {
        $receipt = GoodsReceipt::factory()->create(['client_id' => $item->client_id, 'supplier_id' => null]);
        GoodsReceiptLine::factory()->for($receipt)->for($item)->for($location)->create([
            'quantity_units' => $pallets * 10, 'units_per_pallet' => 10, 'pallet_count' => $pallets,
            'physical_pallet_count' => $counted ? $pallets : null, 'pico_units' => null, 'lot' => $lot,
        ]);

        return $receipt;
    }
}
