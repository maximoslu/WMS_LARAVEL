<?php

namespace Tests\Support;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\Stock\LogisticUnits;
use App\Services\Stock\StockReservations;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Str;

final class GuidedPickingRouteFixture
{
    public static function make(string $rotation = 'fefo', bool $reverseRotation = false, bool $shortage = false): array
    {
        (new RoleSeeder)->run();
        $client = Client::factory()->create([
            'name' => 'Cliente recorrido ficticio', 'stock_reservations_enabled_at' => now(), 'stock_rotation_policy' => $rotation,
        ]);
        $warehouse = Warehouse::factory()->for($client)->create(['name' => 'Nave recorrido ficticio', 'active' => true]);
        $scope = ['client_id' => $client->id, 'warehouse_id' => $warehouse->id];
        $admin = User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->sole())
            ->create(['name' => 'Administración recorrido', 'email' => 'admin@route.test']);
        $operator = User::factory()->withRole(Role::query()->where('slug', Role::ALMACEN)->sole())
            ->create(['name' => 'Operaria recorrido', 'email' => 'operaria@route.test']);
        foreach ([$admin, $operator] as $actor) {
            OperationalTaskScope::query()->create($scope + ['user_id' => $actor->id, 'enabled' => true]);
        }

        $locations = collect([['A-02', 'A', '2'], ['A-10', 'A', '10'], ['B-01', 'B', '1']])
            ->mapWithKeys(fn (array $source) => [$source[0] => Location::factory()->for($warehouse)->create([
                'code' => $source[0], 'zone' => $source[1], 'aisle' => $source[2],
                'rack' => '1', 'level' => '1', 'position' => '1', 'active' => true,
            ])]);
        $order = MerchandiseRequest::factory()->for($client)->create([
            'requested_date' => today()->addDays(2), 'status' => MerchandiseRequest::STATUS_PENDING,
        ]);
        $serialItem = $client->items()->create([
            'sku' => 'QA-RUTA-SER', 'description' => 'Referencia serializada', 'merchandise_management_mode' => 'units',
            'active' => true, 'units_per_pallet' => 0, 'catalog' => ['shelf_life' => ['serial' => 'required', 'expiry' => 'required']],
        ]);
        $serialLine = self::line($order, $serialItem, 'unit', $shortage ? 3 : 2);
        // FEFO and FIFO deliberately disagree unless reverseRotation requests the safe fallback case.
        $dates = ($rotation === 'fifo') !== $reverseRotation ? [8, 2] : [2, 8];
        foreach ([['A-02', 'LOTE-A', 'QA-A-001', 0], ['B-01', 'LOTE-B', 'QA-B-001', 1]] as [$code, $lot, $serial, $slot]) {
            $receipt = GoodsReceipt::factory()->for($client)->create([
                'supplier_id' => null, 'received_at' => today()->subDays($dates[$slot]), 'notify_on_confirmation' => false,
            ]);
            $line = GoodsReceiptLine::factory()->for($receipt)->for($serialItem)->for($locations[$code])->create([
                'sku' => $serialItem->sku, 'quantity_units' => 1, 'units_per_pallet' => 0, 'pallet_count' => 0,
                'pico_units' => null, 'lot' => $lot, 'serial_numbers' => [$serial],
                'shelf_life' => ['expiry' => today()->addDays($dates[$slot])->toDateString()],
            ]);
            app(GoodsReceiptConfirmationService::class)->confirm($receipt, $admin);
            $batch = InventoryMovement::query()->where('source_line_id', $line->id)
                ->where('movement_type', InventoryMovement::RECEIPT)->sole()->stock_pallet_id;
            app(StockReservations::class)->revise($order, $serialLine->id, $batch, 1, (string) Str::uuid(), $admin, serials: [$serial]);
        }

        foreach ([['QA-RUTA-PAL', 'B-01', 'pallet', 5], ['QA-RUTA-U1', 'A-02', 'unit', 2],
            ['QA-RUTA-U2', 'A-10', 'unit', 3], ['QA-RUTA-U3', 'A-02', 'unit', 4]] as [$sku, $code, $mode, $units]) {
            $pallet = $mode === 'pallet';
            $item = $client->items()->create([
                'sku' => $sku, 'description' => 'Referencia ficticia '.$sku,
                'merchandise_management_mode' => $pallet ? 'pallets' : 'units', 'active' => true,
                'units_per_pallet' => $pallet ? $units : 0,
            ]);
            $batch = StockPallet::factory()->for($item)->for($locations[$code])->create([
                'lot' => 'LOTE-'.$sku, 'units_per_pallet' => $pallet ? $units : 0, 'quantity_units' => $units,
                'full_pallets' => $pallet ? 1 : 0, 'peaks_count' => 0, 'peak_1' => 0, 'warehouse_pallets' => $pallet ? 1 : null,
            ]);
            $line = self::line($order, $item, $mode, $units);
            $unit = $pallet ? app(LogisticUnits::class)->issue($batch, 0, [], (string) Str::uuid(), $admin) : null;
            app(StockReservations::class)->revise($order, $line->id, $batch->id, $units, (string) Str::uuid(), $admin, logisticUnitId: $unit?->id);
        }

        return compact('client', 'warehouse', 'scope', 'admin', 'operator', 'order', 'locations');
    }

    private static function line(MerchandiseRequest $order, Item $item, string $mode, int $units): MerchandiseRequestLine
    {
        return $order->lines()->create([
            'item_id' => $item->id, 'sku' => $item->sku, 'description' => $item->description, 'line_type' => $mode,
            'requested_units' => $units, 'requested_pallets' => $mode === 'pallet' ? 1 : 0,
            'requested_peaks' => 0, 'units_per_pallet' => $item->units_per_pallet,
        ]);
    }
}
