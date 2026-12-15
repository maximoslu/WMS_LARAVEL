<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\Stock\CiAutoUnitConversionPlan;
use App\Services\Stock\ConvertCiAutoUnits;
use App\Support\Stock\StockLinePayloadResolver;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CiAutoUnitDeficitTest extends TestCase
{
    use RefreshDatabase;

    public function test_conversion_preserves_the_negative_batch_and_switches_on_the_audited_exception(): void
    {
        Storage::fake('local');
        $client = Client::factory()->create(['id' => 4, 'code' => 'TIAUTO']);
        $item = Item::factory()->for($client)->create(['sku' => 'P-NEG']);
        $batch = StockPallet::factory()->for($client)->for($item)->create([
            'lot' => 'NEGATIVO', 'quantity_units' => -8, 'warehouse_pallets' => 0, 'peak_1' => 0,
        ]);
        $plan = app(CiAutoUnitConversionPlan::class)->inspect(4, 'TIAUTO', true);
        $service = app(ConvertCiAutoUnits::class);
        $actor = $this->actor(Role::ADMINISTRACION);
        $result = $service->execute(4, 'TIAUTO', $plan['fingerprint'], $actor, includeDeficits: true);
        $this->assertSame(1, $result['negative_batches']);
        $this->assertSame(-8, $result['negative_units']);
        $this->assertSame(-8, $batch->fresh()->quantity_units);
        $this->assertSame('NEGATIVO', $batch->fresh()->lot);
        $this->assertTrue($client->fresh()->allowsUnitStockDeficit());
        $this->assertTrue($service->execute(4, 'TIAUTO', $plan['fingerprint'], $actor, includeDeficits: true)['replayed']);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_partial_dispatch_consumes_available_units_and_records_only_the_shortfall(): void
    {
        $client = Client::factory()->create(['id' => 4, 'code' => 'TIAUTO', 'allow_unit_stock_deficit' => true]);
        $this->actingAs($this->actor(Role::ALMACEN));
        foreach ([3, 0, -2, null] as $initial) {
            $item = Item::factory()->for($client)->create(['merchandise_management_mode' => 'units']);
            $stock = $initial === null ? null : StockPallet::factory()->for($client)->for($item)->create([
                'lot' => 'LOTE', 'quantity_units' => $initial, 'warehouse_pallets' => 0, 'units_per_pallet' => 0, 'peak_1' => 0,
            ]);
            $dispatch = GoodsDispatch::factory()->for($client)->create(['status' => GoodsDispatch::STATUS_PREPARING]);
            $line = $dispatch->lines()->create([
                'item_id' => $item->id, 'sku' => $item->sku, 'description' => $item->description, 'line_type' => 'unit',
                'stock_pallet_id' => $stock?->id, 'lot' => 'LOTE', 'pallets' => 0, 'requested_units' => 9,
            ]);
            $this->patch(route('dispatches.confirm-loading', $dispatch), [
                'lines' => [['line_id' => $line->id, 'stock_pallet_id' => $stock?->id, 'loaded_quantity' => 5]],
            ])->assertSessionHasNoErrors();
            $dispatch->update(['status' => GoodsDispatch::STATUS_SENT]);
            $workflow = app(GoodsDispatchWorkflowService::class);
            $this->assertTrue($workflow->applyMissingStock($dispatch));
            $this->assertFalse($workflow->applyMissingStock($dispatch));
            $this->assertSame(($initial ?? 0) - 5, (int) StockPallet::query()->where('item_id', $item->id)->sum('quantity_units'));
            $this->assertSame(-5, (int) InventoryMovement::query()->where('item_id', $item->id)->sum('units_delta'));
            $this->assertSame(0, (int) StockPallet::query()->where('item_id', $item->id)->sum('warehouse_pallets'));
        }
    }

    public function test_flag_is_reversible_and_cannot_grant_deficits_to_another_client(): void
    {
        $client = Client::factory()->create(['id' => 4, 'code' => 'TIAUTO', 'allow_unit_stock_deficit' => true]);
        $other = Client::factory()->create(['allow_unit_stock_deficit' => true]);
        $this->assertFalse($other->allowsUnitStockDeficit());
        $this->actingAs($this->actor(Role::ADMINISTRACION))->put(route('clients.update', $client), [
            'name' => $client->name, 'code' => $client->code, 'active' => true, 'allow_unit_stock_deficit' => false,
        ])->assertSessionHasNoErrors();
        $this->assertFalse($client->fresh()->allowsUnitStockDeficit());
        foreach ([$client, $other] as $owner) {
            $item = Item::factory()->for($owner)->create(['merchandise_management_mode' => 'units']);
            $this->assertNotEmpty(app(StockLinePayloadResolver::class)->resolve($owner->id, [
                ['item_id' => $item->id, 'line_type' => 'unit', 'quantity' => 1],
            ], requireAvailableStock: true)['errors']);
        }
    }

    private function actor(string $role): User
    {
        $this->seed(RoleSeeder::class);

        return User::factory()->create(['role_id' => Role::query()->where('slug', $role)->sole()->id]);
    }
}
