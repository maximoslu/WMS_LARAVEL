<?php

namespace Tests\Feature;

use App\Enums\MerchandiseManagementMode;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class ManualBoxDispatchTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_dispatch_converts_whole_boxes_and_preserves_the_original_factor(): void
    {
        Bus::fake();
        $this->seed(RoleSeeder::class);
        $operator = User::factory()->withRole(Role::where('slug', Role::ALMACEN)->sole())->create();
        $client = Client::factory()->create(['allow_unit_stock_deficit' => true]);
        $item = Item::factory()->for($client)->create([
            'sku' => 'QA001-CAJAS',
            'merchandise_management_mode' => MerchandiseManagementMode::UnitsAndPallets,
            'catalog' => ['packages' => [['name' => 'Caja ordinaria', 'units_per_box' => 6]]],
        ]);
        $batch = StockPallet::factory()->for($client)->for($item)->create([
            'quantity_units' => 18, 'units_per_pallet' => 0, 'full_pallets' => 0,
            'warehouse_pallets' => 0, 'peak_1' => 18, 'peaks_count' => 1, 'lot' => 'LOTE-CAJAS',
        ]);
        $this->actingAs($operator);
        $data = $this->getJson(route('ajax.stock-variants', ['q' => $item->sku, 'client_id' => $client->id, 'include_boxes' => 1]))
            ->assertOk()->json('data');
        $this->assertSame(3, collect($data)->where('line_type', 'box')->sole()['quantity_max']);

        $payload = [
            'client_id' => $client->id,
            'transport_mode' => 'client',
            'transport' => ['tractor_plate' => '0000ZZZ', 'carrier_name' => 'Transporte ficticio', 'carrier_tax_id' => '00000000T'],
            'lines' => ['box' => [
                'item_id' => $item->id, 'stock_pallet_id' => $batch->id, 'line_type' => 'box',
                'box_name' => 'Caja ordinaria', 'quantity' => 3,
            ]],
        ];
        $invalid = $payload;
        $invalid['lines']['box']['box_name'] = 'Caja inexistente';
        $this->post(route('dispatches.store'), $invalid)->assertSessionHasErrors('lines.box.box_name');
        $invalid = $payload;
        $invalid['lines']['box']['quantity'] = 4;
        $this->post(route('dispatches.store'), $invalid)->assertSessionHasErrors('lines.box.quantity');
        $this->assertSame(0, GoodsDispatch::count());

        $this->post(route('dispatches.store'), $payload)->assertSessionDoesntHaveErrors();
        $dispatch = GoodsDispatch::sole();
        $line = $dispatch->lines()->sole();
        $this->assertSame(18, $line->requestedUnitsTotal());
        $this->assertSame(['name' => 'Caja ordinaria', 'units_per_box' => 6], $line->box_package);
        $item->update(['catalog' => ['packages' => [['name' => 'Caja ordinaria', 'units_per_box' => 8]]]]);
        $this->get(route('dispatches.show', $dispatch))->assertOk()->assertSeeText('Cajas cargadas')->assertSeeText('6 uds/caja');

        $linePayload = ['line_id' => $line->id, 'stock_pallet_id' => $batch->id];
        $confirm = fn (array $input) => $this->patch(route('dispatches.confirm-loading', $dispatch), [
            'vehicle_type' => 'rigid', 'lines' => ['box' => $linePayload + $input],
        ]);
        $confirm(['loaded_boxes' => 4])->assertSessionHasErrors('lines.box.loaded_boxes');
        $confirm(['loaded_partial_units' => 7])->assertSessionHasErrors();
        $confirm(['loaded_boxes' => 2])->assertSessionDoesntHaveErrors();
        $this->assertSame(12, $line->fresh()->loadedUnitsTotal());
        $this->assertSame(18, $batch->fresh()->quantity_units);

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->patch(route('dispatches.update-status', $dispatch), ['status' => GoodsDispatch::STATUS_SENT])
                ->assertSessionDoesntHaveErrors();
        }
        $this->assertSame(6, $batch->fresh()->quantity_units);
        $this->assertSame(-12, (int) InventoryMovement::where('movement_type', InventoryMovement::DISPATCH)->sole()->units_delta);
        $html = view('dispatches.delivery-note-pdf', [
            'dispatch' => $dispatch->fresh(['client', 'lines.allocations']),
        ])->render();
        $this->assertStringContainsString('2 cajas × 6 uds', $html);
        $this->assertStringContainsString('LOTE-CAJAS', $html);
    }
}
