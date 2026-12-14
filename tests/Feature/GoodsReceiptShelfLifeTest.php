<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\GoodsDispatches\StockDispatchAllocationService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class GoodsReceiptShelfLifeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create([
            'role_id' => Role::query()->where('slug', Role::ADMINISTRACION)->valueOrFail('id'),
        ]);
        $this->actingAs($user);
    }

    public function test_shared_lot_keeps_each_physical_batch_and_legacy_stock_independent(): void
    {
        $item = Item::factory()->for(Client::factory())->create([
            'units_per_pallet' => 100,
            'catalog' => ['shelf_life' => ['expiry' => 'required', 'best_before' => 'optional']],
        ]);
        $legacy = StockPallet::factory()->for($item)->create([
            'client_id' => $item->client_id, 'lot' => 'COMUN', 'units_per_pallet' => 100,
            'quantity_units' => 50, 'location_id' => null, 'location_text' => null,
        ]);
        $historical = $legacy->fresh()->getRawOriginal();

        $this->post(route('goods-receipts.store'), $this->payload($item, 'FECHA', [
            'expiry_date' => '2027-01-31', 'best_before_date' => '2027-01-15',
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $receipt = GoodsReceipt::query()->where('receipt_number', 'FECHA')->sole();
        $this->assertEquals(['expiry' => '2027-01-31', 'best_before' => '2027-01-15'], $receipt->lines()->sole()->shelf_life);
        $edit = $this->get(route('goods-receipts.edit', $receipt))->assertOk();
        $this->assertSame('2027-01-31', $edit->viewData('lineValues')[0]['expiry_date'] ?? null);
        $this->assertStringContainsString('2027-01-31', $edit->getContent(), 'La fecha se debe mostrar en el formulario.');
        $this->patch(route('goods-receipts.confirm', $receipt))->assertRedirect()->assertSessionHasNoErrors();

        $this->post(route('goods-receipts.store'), $this->payload($item, 'DESCONOCIDA', [
            'expiry_unknown' => '1',
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $otherReceipt = GoodsReceipt::query()->where('receipt_number', 'DESCONOCIDA')->sole();
        $this->patch(route('goods-receipts.confirm', $otherReceipt))->assertRedirect()->assertSessionHasNoErrors();

        $stock = StockPallet::query()->where('item_id', $item->id)->orderBy('id')->get();
        $this->assertCount(3, $stock);
        $this->assertSame($historical, $stock[0]->getRawOriginal());
        $this->assertSame(300, $stock->sum('quantity_units'));
        $this->assertEquals(['expiry' => '2027-01-31', 'best_before' => '2027-01-15'], $stock[1]->shelf_life);
        $this->assertSame(['expiry' => 'unknown'], $stock[2]->shelf_life);
        $this->assertSame(1, $stock[1]->full_pallets);
        $this->assertSame(25, $stock[1]->peak_1);
        $this->assertSame('2.00', $stock[1]->warehouse_pallets);
        $movement = InventoryMovement::query()->where('source_id', $receipt->id)->where('movement_type', InventoryMovement::RECEIPT)->sole();
        $this->assertEquals($stock[1]->shelf_life, $movement->metadata['shelf_life']);

        $this->get(route('goods-receipts.show', $receipt))
            ->assertOk()->assertSeeText('Caducidad')->assertSeeText('31/01/2027')
            ->assertSeeText('Consumo preferente')->assertSeeText('15/01/2027');
    }

    public function test_only_enabled_policy_is_enforced_and_minimum_requires_a_known_date(): void
    {
        $item = Item::factory()->for(Client::factory())->create([
            'units_per_pallet' => 100,
            'catalog' => ['shelf_life' => ['best_before' => 'required', 'best_before_min_days' => 10]],
        ]);

        $this->post(route('goods-receipts.store'), $this->payload($item, 'MINIMA', [
            'best_before_unknown' => '1',
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $receipt = GoodsReceipt::query()->where('receipt_number', 'MINIMA')->sole();
        $this->patch(route('goods-receipts.confirm', $receipt))->assertRedirect()->assertSessionHasErrors('goods_receipt');
        $this->assertDatabaseCount('stock_pallets', 0);

        $this->put(route('goods-receipts.update', $receipt), $this->payload($item, 'MINIMA', [
            'best_before_date' => '2026-12-24',
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $this->patch(route('goods-receipts.confirm', $receipt))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['best_before' => '2026-12-24'], StockPallet::query()->sole()->shelf_life);
    }

    public function test_serials_are_unique_per_item_and_partial_dispatch_preserves_other_units(): void
    {
        $item = Item::factory()->for(Client::factory())->create([
            'units_per_pallet' => 2,
            'catalog' => ['shelf_life' => ['serial' => 'required']],
        ]);
        $other = Item::factory()->for(Client::factory())->create([
            'sku' => $item->sku,
            'units_per_pallet' => 2,
            'catalog' => $item->catalog,
        ]);

        foreach ([
            [$item, 'SERIE-A', "0001\n0002\nAb-03", true],
            [$item, 'SERIE-REPETIDA', "ab-03\n0004\n0005", false],
            [$other, 'SERIE-OTRO-CLIENTE', "0001\n0002\nAb-03", true],
        ] as [$article, $number, $serials, $success]) {
            $payload = $this->payload($article, $number, []);
            $payload['lines'][0] = array_replace($payload['lines'][0], [
                'quantity_units' => 3, 'units_per_pallet' => 2, 'serial_numbers' => $serials,
            ]);
            $this->post(route('goods-receipts.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
            $receipt = GoodsReceipt::query()->where('receipt_number', $number)->sole();
            $response = $this->patch(route('goods-receipts.confirm', $receipt))->assertRedirect();
            $success ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('goods_receipt');
        }

        $stock = StockPallet::query()->where('item_id', $item->id)->sole();
        $this->assertSame(['0001', '0002', 'Ab-03'], $stock->serialNumbers());
        $dispatch = GoodsDispatch::factory()->create(['client_id' => $item->client_id]);
        $line = GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->for($item)->create(['units_per_pallet' => 2]);
        $allocation = $line->allocations()->create([
            'stock_pallet_id' => $stock->id,
            'units_per_pallet' => 2,
            'loaded_pallets' => 0,
            'loaded_partial_units' => 1,
            'selected_peaks' => [['index' => 1, 'units' => 1]],
            'serial_numbers' => ['OTRO'],
        ]);
        $service = app(StockDispatchAllocationService::class);
        try {
            DB::transaction(fn () => $service->apply($dispatch));
            $this->fail('Se aceptó una serie que no pertenece a la partida.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('dispatch', $exception->errors());
        }
        $this->assertSame(3, $stock->fresh()->quantity_units);
        $allocation->update(['serial_numbers' => ['ab-03']]);
        DB::transaction(fn () => $service->apply($dispatch));

        $stock->refresh();
        $this->assertSame(2, $stock->quantity_units);
        $this->assertSame(1, $stock->full_pallets);
        $this->assertSame(0, $stock->peaks_count);
        $this->assertSame('1.00', $stock->warehouse_pallets);
        $this->assertSame(['0001', '0002'], $stock->serialNumbers());
        $this->assertSame(['0001', '0002', 'Ab-03'], StockPallet::query()->where('item_id', $other->id)->sole()->serialNumbers());
        $movement = InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->sole();
        $this->assertSame('Ab-03', $movement->metadata['stock_serials'][0]['number']);
        $this->assertSame(-1, $movement->units_delta);
    }

    private function payload(Item $item, string $number, array $dates): array
    {
        return [
            'client_id' => $item->client_id,
            'receipt_number' => $number,
            'received_at' => '2026-12-14',
            'camion_propio' => '1',
            'lines' => [$dates + [
                'item_id' => $item->id,
                'lot' => 'COMUN',
                'quantity_units' => 125,
                'units_per_pallet' => 100,
            ]],
        ];
    }
}
