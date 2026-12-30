<?php

namespace Database\Seeders;

use App\Enums\MerchandiseManagementMode;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Support\Mobile\MobileLabBoundary;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class MobileRelocationLabSeeder extends Seeder
{
    public function run(GoodsReceiptConfirmationService $receipts): void
    {
        $cohort = getenv('WMS_MOBILE_RELOCATION_COHORT');
        $server = getenv('WMS_MOBILE_RELOCATION_ISOLATED_UUID');
        if (! is_string($cohort) || ! preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort)
            || ! is_string($server) || ! Str::isUuid($server)
            || config('mobile.relocations_enabled') !== true || ! MobileLabBoundary::hasMarkedSchema()
            || ! hash_equals(strtolower($server), strtolower((string) DB::scalar('SELECT @@server_uuid')))) {
            throw new RuntimeException('Este ensayo exige opt-in, cohorte nueva y UUID del motor aislado de reubicación.');
        }

        DB::transaction(function () use ($cohort, $receipts): void {
            $warehouse = Warehouse::query()->where('code', 'N90101')->where('active', true)
                ->whereHas('client', fn ($client) => $client->where('code', 'MOB-AURORA')->where('active', true))->sole();
            $operator = User::query()->where('email', 'almacen@mobile-lab.test')->where('active', true)->sole();
            $prefix = 'MOB-'.$cohort;
            if (GoodsReceipt::query()->where('receipt_number', $prefix.'-ENT')->exists()) {
                throw new RuntimeException('Usa una cohorte nueva para conservar los resultados del ensayo anterior.');
            }

            $grouped = config('mobile.variant') === 'grouped';
            $cases = $grouped ? ['REPLAY', 'RACE', 'LOSS'] : ['REPLAY', 'RACE'];
            $locations = [];
            foreach ($grouped ? ['ORIGIN', 'A', 'B', 'C'] : ['ORIGIN', 'A', 'B'] as $suffix) {
                $location = Location::query()->create([
                    'warehouse_id' => $warehouse->id, 'code' => $prefix.'-'.$suffix,
                    'name' => 'Ubicación sintética de reubicación', 'active' => true,
                ]);
                $locations[$suffix] = $location;
                $facts = ['type' => 'estanteria', 'use' => 'available', 'product_units' => $suffix === 'ORIGIN' ? 7 * count($cases) : 14, 'families' => ['*']];
                $facts = array_map(fn ($value): array => ['status' => 'accredited', 'value' => $value], $facts);
                foreach (['dimensions', 'logistic_units', 'volume_cm3', 'weight_g'] as $axis) {
                    $facts[$axis] = ['status' => 'not_applicable'];
                }
                LocationCapacitySetting::query()->create(['location_id' => $location->id, 'version' => 1, 'facts' => $facts]);
            }
            $receipt = GoodsReceipt::query()->create([
                'receipt_number' => $prefix.'-ENT', 'client_id' => $warehouse->client_id, 'created_by' => $operator->id,
                'status' => GoodsReceipt::STATUS_DRAFT, 'received_at' => now()->toDateString(), 'notify_on_confirmation' => false,
            ]);
            foreach ($cases as $case) {
                $item = Item::query()->create([
                    'client_id' => $warehouse->client_id, 'sku' => $prefix.'-'.$case,
                    'description' => 'Referencia sintética de reubicación', 'units_per_pallet' => 0,
                    'merchandise_management_mode' => MerchandiseManagementMode::Units,
                    'default_location_id' => $locations['ORIGIN']->id, 'status' => Item::STATUS_ACTIVE, 'active' => true,
                ]);
                $receipt->lines()->create([
                    'item_id' => $item->id, 'sku' => $item->sku, 'description' => $item->description,
                    'location_id' => $locations['ORIGIN']->id, 'lot' => $prefix.'-'.$case, 'quantity_units' => 7, 'units_per_pallet' => 0,
                ]);
            }
            $receipts->confirm($receipt, $operator);
        });
    }
}
