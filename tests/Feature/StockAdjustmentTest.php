<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_superadmin_can_view_and_execute_stock_adjustments(): void
    {
        [$client, $item, $stockPallet] = $this->stockFixture();

        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->get(route('stock.adjustments.create', [
                'client_id' => $client->id,
                'item_id' => $item->id,
                'stock_pallet_id' => $stockPallet->id,
            ]))
            ->assertOk()
            ->assertSee('Regularizar stock')
            ->assertSee('Aplicar regularizacion');

        foreach ([Role::ADMINISTRACION, Role::ALMACEN, Role::CLIENTE] as $roleSlug) {
            $user = $this->makeUserWithRole($roleSlug, $roleSlug === Role::CLIENTE ? $client : null);

            $this->actingAs($user)
                ->get(route('stock.adjustments.create'))
                ->assertForbidden();

            $this->actingAs($user)
                ->post(route('stock.adjustments.store'), $this->validPayload($client, $item, $stockPallet))
                ->assertForbidden();
        }

        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->post(route('stock.adjustments.store'), $this->validPayload($client, $item, $stockPallet, [
                'full_pallets' => 1,
                'peak_units' => 0,
            ]))
            ->assertRedirect(route('stock.adjustments.create', [
                'client_id' => $client->id,
                'item_id' => $item->id,
                'stock_pallet_id' => $stockPallet->id,
            ]));
    }

    public function test_stock_index_shows_regularize_button_only_for_superadmin(): void
    {
        [$client] = $this->stockFixture();

        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->get(route('stock.index', ['client_id' => $client->id]))
            ->assertOk()
            ->assertSee('Regularizar')
            ->assertSee(route('stock.adjustments.create', ['client_id' => $client->id]), false);

        foreach ([Role::ADMINISTRACION, Role::ALMACEN, Role::CLIENTE] as $roleSlug) {
            $user = $this->makeUserWithRole($roleSlug, $roleSlug === Role::CLIENTE ? $client : null);

            $this->actingAs($user)
                ->get(route('stock.index', $roleSlug === Role::CLIENTE ? [] : ['client_id' => $client->id]))
                ->assertOk()
                ->assertDontSee('Regularizar');
        }
    }

    public function test_superadmin_adds_stock_to_existing_batch_and_records_traceability(): void
    {
        [$client, $item, $stockPallet, $location] = $this->stockFixture([
            'lot' => 'LOT-AJUSTE',
            'quantity_units' => 1000,
            'units_per_pallet' => 100,
            'stock_category' => StockPallet::CATEGORY_BLOCKED,
            'status' => StockPallet::STATUS_BLOCKED,
        ]);

        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->post(route('stock.adjustments.store'), $this->validPayload($client, $item, $stockPallet, [
                'full_pallets' => 2,
                'peak_units' => 30,
                'note' => 'Regularización manual de prueba.',
            ]))
            ->assertSessionHasNoErrors();

        $fresh = $stockPallet->fresh();

        $this->assertSame(1230, $fresh->quantity_units);
        $this->assertSame(12, $fresh->full_pallets);
        $this->assertSame(1, $fresh->peaks_count);
        $this->assertSame(30, $fresh->peak_1);
        $this->assertSame($client->id, $fresh->client_id);
        $this->assertSame($item->id, $fresh->item_id);
        $this->assertSame('LOT-AJUSTE', $fresh->lot);
        $this->assertSame($location->id, $fresh->location_id);
        $this->assertSame(StockPallet::CATEGORY_BLOCKED, $fresh->stock_category);
        $this->assertSame(StockPallet::STATUS_BLOCKED, $fresh->status);

        $movement = InventoryMovement::query()->latest('id')->firstOrFail();
        $this->assertSame(InventoryMovement::MANUAL_ADJUSTMENT, $movement->movement_type);
        $this->assertSame(230, $movement->units_delta);
        $this->assertSame('manual_superadmin_adjustment', $movement->source);
        $this->assertSame('add', $movement->metadata['action']);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'stock_manual_adjustment_added',
            'auditable_id' => $stockPallet->id,
        ]);
    }

    public function test_superadmin_adds_complete_pallets_and_multiple_peaks_without_losing_existing_peaks(): void
    {
        [$client, $item, $stockPallet] = $this->stockFixture([
            'quantity_units' => 19800,
            'units_per_pallet' => 5000,
            'full_pallets' => 2,
            'peak_1' => 4800,
            'peak_2' => 5000,
            'warehouse_pallets' => 4,
        ]);

        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->post(route('stock.adjustments.store'), $this->validPayload($client, $item, $stockPallet, [
                'full_pallets' => 3,
                'units_per_pallet' => 5000,
                'peaks' => [4800, 4700],
                'note' => 'Regularización de inventario contado en almacén.',
            ]))
            ->assertSessionHasNoErrors();

        $fresh = $stockPallet->fresh();

        $this->assertSame(44300, $fresh->quantity_units);
        $this->assertSame(5, $fresh->full_pallets);
        $this->assertSame(4, $fresh->peaks_count);
        $this->assertSame(4800, $fresh->peak_1);
        $this->assertSame(5000, $fresh->peak_2);
        $this->assertSame(4800, $fresh->peak_3);
        $this->assertSame(4700, $fresh->peak_4);
        $this->assertSame(9.0, (float) $fresh->warehouse_pallets);

        $movement = InventoryMovement::query()->latest('id')->firstOrFail();
        $this->assertSame(24500, $movement->units_delta);
        $this->assertSame([4800, 4700], $movement->metadata['peaks_requested']);
        $this->assertSame([4800, 5000, 4800, 4700], array_values(array_filter($movement->peaks_after)));
    }

    public function test_adjustment_adds_more_than_ten_peaks_and_keeps_remaining_positions_on_removal(): void
    {
        [$client, $item, $batch] = $this->stockFixture([
            'quantity_units' => 100,
            'units_per_pallet' => 100,
            'peak_1' => 0,
        ]);
        $peaks = range(1, 25);
        $actor = $this->makeUserWithRole(Role::SUPERADMIN);
        $this->actingAs($actor)->post(route('stock.adjustments.store'), $this->validPayload($client, $item, $batch, [
            'full_pallets' => 0,
            'units_per_pallet' => 100,
            'peaks' => $peaks,
        ]))->assertSessionHasNoErrors();

        $this->assertSame(425, $batch->fresh()->quantity_units);
        $this->assertSame($peaks, array_values($batch->fresh()->peakPositions()));

        $this->post(route('stock.adjustments.store'), $this->validPayload($client, $item, $batch, [
            'action' => 'remove',
            'full_pallets' => 0,
            'units_per_pallet' => 100,
            'peaks' => [11],
            'note' => 'Se retira el pico once tras el recuento.',
        ]))->assertSessionHasNoErrors();

        $this->assertSame(414, $batch->fresh()->quantity_units);
        $this->assertSame(0, $batch->fresh()->peakQuantity(11));
        $this->assertSame(25, $batch->fresh()->peakQuantity(25));
        $this->assertSame(24, $batch->fresh()->peaks_count);
    }

    public function test_superadmin_can_add_only_multiple_peaks_to_stock_without_location(): void
    {
        [$client, $item, $stockPallet] = $this->stockFixture([
            'location_id' => null,
            'location_text' => null,
            'lot' => 'NO LOTE',
            'quantity_units' => 0,
            'full_pallets' => 0,
            'warehouse_pallets' => 0,
        ]);

        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->post(route('stock.adjustments.store'), $this->validPayload($client, $item, $stockPallet, [
                'full_pallets' => 0,
                'peaks' => [5000, 4800, 4700],
                'note' => 'Regularización por tres picos sin ubicación.',
            ]))
            ->assertSessionHasNoErrors();

        $fresh = $stockPallet->fresh();

        $this->assertSame(14500, $fresh->quantity_units);
        $this->assertSame(0, $fresh->full_pallets);
        $this->assertSame(3, $fresh->peaks_count);
        $this->assertSame([5000, 4800, 4700], [$fresh->peak_1, $fresh->peak_2, $fresh->peak_3]);
        $this->assertSame(3.0, (float) $fresh->warehouse_pallets);
        $this->assertNull($fresh->location_id);
        $this->assertSame('NO LOTE', $fresh->lot);
    }

    public function test_adjustment_page_renders_pallet_peak_and_reason_controls(): void
    {
        [$client, $item, $stockPallet] = $this->stockFixture();

        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->get(route('stock.adjustments.create', [
                'client_id' => $client->id,
                'item_id' => $item->id,
                'stock_pallet_id' => $stockPallet->id,
            ]))
            ->assertOk()
            ->assertSee('Vas a regularizar esta partida')
            ->assertSee('¿Qué quieres regularizar?')
            ->assertSee('Quitar stock')
            ->assertSee('Palés completos a añadir')
            ->assertSee('Unidades por palé')
            ->assertSee('Añadir pico')
            ->assertSee('Motivo de regularización')
            ->assertSee('Total calculado')
            ->assertSee('Diferencia a aplicar')
            ->assertDontSee('name="location_id"', false);
    }

    public function test_adjustment_page_automatically_targets_the_only_batch_with_stock(): void
    {
        [$client, $item, $stockPallet] = $this->stockFixture([
            'quantity_units' => 7000,
            'units_per_pallet' => 7000,
            'full_pallets' => 1,
        ]);

        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->get(route('stock.adjustments.create', [
                'client_id' => $client->id,
                'item_id' => $item->id,
            ]))
            ->assertOk()
            ->assertSee('Vas a regularizar esta partida')
            ->assertSee('1 palé')
            ->assertSee('7.000 uds disponibles')
            ->assertSee('name="stock_pallet_id" value="'.$stockPallet->id.'"', false)
            ->assertSee('name="units_per_pallet" value="7000"', false);
    }

    public function test_empty_batch_uses_the_current_item_standard_when_stock_is_added_again(): void
    {
        [$client, $item, $stockPallet] = $this->stockFixture([
            'quantity_units' => 0,
            'units_per_pallet' => 6500,
            'full_pallets' => 0,
            'warehouse_pallets' => 0,
        ]);
        $item->update(['units_per_pallet' => 6000]);
        $user = $this->makeUserWithRole(Role::SUPERADMIN);

        $this->actingAs($user)
            ->get(route('stock.adjustments.create', [
                'client_id' => $client->id,
                'item_id' => $item->id,
                'stock_pallet_id' => $stockPallet->id,
            ]))
            ->assertOk()
            ->assertSee('La partida está vacía: se aplicará el estándar actual del artículo al añadir nuevos palés.')
            ->assertSee('name="units_per_pallet" value="6000"', false)
            ->assertDontSee('name="units_per_pallet" value="6000" min="1" step="1" class="auth-input" data-adjustment-units-per-pallet required readonly', false);

        $this->actingAs($user)
            ->post(route('stock.adjustments.store'), $this->validPayload($client, $item, $stockPallet, [
                'full_pallets' => 14,
                'units_per_pallet' => 6000,
                'note' => 'Regularización tras actualizar el estándar del artículo.',
            ]))
            ->assertSessionHasNoErrors();

        $fresh = $stockPallet->fresh();

        $this->assertSame(6000, $fresh->units_per_pallet);
        $this->assertSame(84000, $fresh->quantity_units);
        $this->assertSame(14, $fresh->full_pallets);
        $this->assertDatabaseHas('inventory_movements', [
            'stock_pallet_id' => $stockPallet->id,
            'units_delta' => 84000,
        ]);
    }

    public function test_adjustment_keeps_the_physical_units_per_pallet_for_a_batch_with_stock(): void
    {
        [$client, $item, $stockPallet] = $this->stockFixture([
            'quantity_units' => 6500,
            'units_per_pallet' => 6500,
            'full_pallets' => 1,
            'warehouse_pallets' => 1,
        ]);
        $item->update(['units_per_pallet' => 6000]);

        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->post(route('stock.adjustments.store'), $this->validPayload($client, $item, $stockPallet, [
                'full_pallets' => 1,
                'units_per_pallet' => 6000,
                'note' => 'No debe cambiar la composición del stock existente.',
            ]))
            ->assertSessionHasErrors('units_per_pallet');

        $fresh = $stockPallet->fresh();

        $this->assertSame(6500, $fresh->units_per_pallet);
        $this->assertSame(6500, $fresh->quantity_units);
    }

    public function test_superadmin_creates_new_batch_without_goods_receipt_or_dispatch(): void
    {
        [$client, $item, , $location] = $this->stockFixture();
        $receiptCount = GoodsReceipt::query()->count();
        $dispatchCount = GoodsDispatch::query()->count();

        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->post(route('stock.adjustments.store'), $this->validPayload($client, $item, null, [
                'mode' => 'new',
                'stock_pallet_id' => null,
                'lot' => 'LOT-NUEVO',
                'location_id' => $location->id,
                'status' => StockPallet::STATUS_OBSOLETE,
                'stock_category' => StockPallet::CATEGORY_OBSOLETE,
                'full_pallets' => 3,
                'peak_units' => 25,
            ]))
            ->assertSessionHasNoErrors();

        $fresh = StockPallet::query()->where('lot', 'LOT-NUEVO')->firstOrFail();

        $this->assertSame(325, $fresh->quantity_units);
        $this->assertSame(3, $fresh->full_pallets);
        $this->assertSame(1, $fresh->peaks_count);
        $this->assertSame(25, $fresh->peak_1);
        $this->assertSame($location->id, $fresh->location_id);
        $this->assertSame(StockPallet::STATUS_OBSOLETE, $fresh->status);
        $this->assertSame(StockPallet::CATEGORY_OBSOLETE, $fresh->stock_category);
        $this->assertSame($receiptCount, GoodsReceipt::query()->count());
        $this->assertSame($dispatchCount, GoodsDispatch::query()->count());
        $this->assertDatabaseHas('inventory_movements', [
            'stock_pallet_id' => $fresh->id,
            'movement_type' => InventoryMovement::MANUAL_ADJUSTMENT,
            'units_delta' => 325,
        ]);
    }

    public function test_new_adjustment_reuses_a_compatible_active_batch(): void
    {
        [$client, $item, $stockPallet, $location] = $this->stockFixture([
            'lot' => 'LOT-REUTILIZAR',
            'quantity_units' => 100,
            'units_per_pallet' => 100,
            'location_id' => null,
            'location_text' => null,
        ]);

        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->post(route('stock.adjustments.store'), $this->validPayload($client, $item, null, [
                'mode' => 'new',
                'stock_pallet_id' => null,
                'lot' => 'LOT-REUTILIZAR',
                'location_id' => null,
                'full_pallets' => 2,
                'peak_units' => 0,
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, StockPallet::query()
            ->where('client_id', $client->id)
            ->where('item_id', $item->id)
            ->where('lot', 'LOT-REUTILIZAR')
            ->whereNull('location_id')
            ->where('active', true)
            ->count());
        $this->assertSame(300, (int) $stockPallet->fresh()->quantity_units);
    }

    public function test_superadmin_removes_stock_without_negative_and_keeps_zero_batch(): void
    {
        [$client, $item, $stockPallet] = $this->stockFixture([
            'quantity_units' => 250,
            'units_per_pallet' => 100,
        ]);
        $dispatchCount = GoodsDispatch::query()->count();

        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->post(route('stock.adjustments.store'), $this->validPayload($client, $item, $stockPallet, [
                'action' => 'remove',
                'full_pallets' => 2,
                'peak_units' => 50,
            ]))
            ->assertSessionHasNoErrors();

        $fresh = $stockPallet->fresh();

        $this->assertTrue($fresh->active);
        $this->assertSame(0, $fresh->quantity_units);
        $this->assertSame(0, $fresh->full_pallets);
        $this->assertSame(0, $fresh->peaks_count);
        $this->assertSame(0, $fresh->peak_1);
        $this->assertSame($dispatchCount, GoodsDispatch::query()->count());
        $this->assertDatabaseHas('inventory_movements', [
            'stock_pallet_id' => $stockPallet->id,
            'movement_type' => InventoryMovement::MANUAL_ADJUSTMENT,
            'units_delta' => -250,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'stock_manual_adjustment_removed',
            'auditable_id' => $stockPallet->id,
        ]);
    }

    public function test_adjustment_validations_reject_unsafe_inputs(): void
    {
        [$client, $item, $stockPallet] = $this->stockFixture([
            'quantity_units' => 100,
            'units_per_pallet' => 100,
        ]);
        $otherClient = Client::factory()->create(['active' => true]);
        $otherItem = Item::factory()->create(['client_id' => $otherClient->id]);
        $inactiveLocation = $this->locationForClient($client, 'OFF-01', false);

        $user = $this->makeUserWithRole(Role::SUPERADMIN);

        $this->actingAs($user)
            ->post(route('stock.adjustments.store'), $this->validPayload($client, $item, $stockPallet, [
                'action' => 'remove',
                'full_pallets' => 2,
                'peak_units' => 0,
            ]))
            ->assertSessionHasErrors('full_pallets');

        $this->actingAs($user)
            ->post(route('stock.adjustments.store'), $this->validPayload($client, $item, $stockPallet, [
                'full_pallets' => 0,
                'peak_units' => 0,
            ]))
            ->assertSessionHasErrors('full_pallets');

        $this->actingAs($user)
            ->post(route('stock.adjustments.store'), $this->validPayload($client, $item, $stockPallet, [
                'peaks' => [-1],
            ]))
            ->assertSessionHasErrors('peaks.0');

        $this->actingAs($user)
            ->post(route('stock.adjustments.store'), $this->validPayload($client, $item, $stockPallet, [
                'note' => '',
            ]))
            ->assertSessionHasErrors('note');

        $this->actingAs($user)
            ->post(route('stock.adjustments.store'), $this->validPayload($client, $item, $stockPallet, [
                'full_pallets' => -1,
            ]))
            ->assertSessionHasErrors('full_pallets');

        $this->actingAs($user)
            ->post(route('stock.adjustments.store'), $this->validPayload($client, $item, null, [
                'mode' => 'new',
                'stock_pallet_id' => null,
                'location_id' => $inactiveLocation->id,
            ]))
            ->assertSessionHasErrors('location_id');

        $this->actingAs($user)
            ->post(route('stock.adjustments.store'), $this->validPayload($client, $otherItem, null, [
                'mode' => 'new',
                'stock_pallet_id' => null,
            ]))
            ->assertSessionHasErrors('item_id');

        $this->assertSame(100, $stockPallet->fresh()->quantity_units);
    }

    public function test_stock_adjustment_hides_and_rejects_equivalent_duplicate_location(): void
    {
        [$client, $item, $stockPallet] = $this->stockFixture();
        $canonicalWarehouse = Warehouse::factory()->create([
            'client_id' => $client->id,
            'code' => '38',
            'name' => 'NAVE 38',
            'active' => true,
        ]);
        $duplicateWarehouse = Warehouse::factory()->create([
            'client_id' => null,
            'code' => '38',
            'name' => 'NAVE 38',
            'active' => true,
        ]);
        $canonicalLocation = Location::factory()->create([
            'warehouse_id' => $canonicalWarehouse->id,
            'code' => '16',
            'active' => true,
        ]);
        $duplicateLocation = Location::factory()->create([
            'warehouse_id' => $duplicateWarehouse->id,
            'code' => '16',
            'active' => true,
        ]);
        $user = $this->makeUserWithRole(Role::SUPERADMIN);

        $content = $this->actingAs($user)
            ->get(route('stock.adjustments.create', [
                'client_id' => $client->id,
                'item_id' => $item->id,
                'new_batch' => 1,
            ]))
            ->assertOk()
            ->assertSee('value="'.$canonicalLocation->id.'"', false)
            ->getContent();

        $this->assertDoesNotMatchRegularExpression('/<option[^>]+value="'.$duplicateLocation->id.'"[^>]*>\s*NAVE 38 - Calle 16\s*<\/option>/s', $content);
        $this->assertSame(1, substr_count($content, 'NAVE 38 - Calle 16'));

        $this->actingAs($user)
            ->post(route('stock.adjustments.store'), $this->validPayload($client, $item, $stockPallet, [
                'mode' => 'new',
                'stock_pallet_id' => null,
                'location_id' => $duplicateLocation->id,
            ]))
            ->assertSessionHasErrors('location_id');

        $this->assertSame(1000, $stockPallet->fresh()->quantity_units);
    }

    public function test_history_shows_last_adjustments_with_user_reference_action_and_delta(): void
    {
        [$client, $item, $stockPallet] = $this->stockFixture([
            'lot' => 'LOT-HISTORIAL',
            'quantity_units' => 100,
            'units_per_pallet' => 100,
        ]);
        $user = $this->makeUserWithRole(Role::SUPERADMIN);

        $this->actingAs($user)
            ->post(route('stock.adjustments.store'), $this->validPayload($client, $item, $stockPallet, [
                'full_pallets' => 1,
                'peak_units' => 0,
                'note' => 'Regularización manual de prueba.',
            ]))
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->get(route('stock.adjustments.create', [
                'client_id' => $client->id,
                'item_id' => $item->id,
                'stock_pallet_id' => $stockPallet->id,
            ]))
            ->assertOk()
            ->assertSee('Ultimas regularizaciones')
            ->assertSee($user->name)
            ->assertSee($item->sku)
            ->assertSee('Anadir')
            ->assertSee('100 uds')
            ->assertSee('LOT-HISTORIAL');
    }

    public function test_stock_adjustments_do_not_break_stock_relocation_import_receipts_or_dispatches(): void
    {
        [$client, $item, $stockPallet] = $this->stockFixture();
        $user = $this->makeUserWithRole(Role::SUPERADMIN);

        $this->actingAs($user)
            ->get(route('stock.index', ['client_id' => $client->id]))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('stock.relocations.create', [
                'client_id' => $client->id,
                'item_id' => $item->id,
                'stock_pallet_id' => $stockPallet->id,
            ]))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('stock.import'))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('goods-receipts.index'))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('dispatches.index'))
            ->assertOk();

        $this->assertSame(0, AuditLog::query()->where('module', 'stock')->count());
    }

    /** @param array<string, mixed> $stockOverrides */
    private function stockFixture(array $stockOverrides = []): array
    {
        $this->seed(RoleSeeder::class);

        $client = Client::factory()->create(['active' => true]);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'SKU-AJUSTE-'.fake()->unique()->numerify('###'),
            'description' => 'Articulo para ajuste manual',
            'units_per_pallet' => 100,
            'stock_category' => StockPallet::CATEGORY_IN_USE,
        ]);
        $location = $this->locationForClient($client, 'AJ-'.fake()->unique()->numerify('##'));
        $stockPallet = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'location_id' => $location->id,
            'lot' => 'LOT-AJUSTE',
            'quantity_units' => 1000,
            'units_per_pallet' => 100,
            'full_pallets' => 10,
            'peaks_count' => 0,
            'warehouse_pallets' => 10,
            'peak_1' => 0,
            'stock_category' => StockPallet::CATEGORY_IN_USE,
            'status' => StockPallet::STATUS_AVAILABLE,
            'active' => true,
            ...$stockOverrides,
        ]);

        return [$client, $item, $stockPallet, $location];
    }

    private function locationForClient(Client $client, string $code, bool $active = true): Location
    {
        $warehouse = Warehouse::factory()->create([
            'client_id' => $client->id,
            'code' => 'WH-'.$code,
            'active' => true,
        ]);

        return Location::factory()->create([
            'warehouse_id' => $warehouse->id,
            'code' => $code,
            'active' => $active,
        ]);
    }

    private function makeUserWithRole(string $roleSlug, ?Client $client = null): User
    {
        $this->seed(RoleSeeder::class);

        $role = Role::query()->where('slug', $roleSlug)->firstOrFail();

        return User::factory()->create([
            'role_id' => $role->id,
            'client_id' => $roleSlug === Role::CLIENTE ? $client?->id : null,
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function validPayload(Client $client, Item $item, ?StockPallet $stockPallet, array $overrides = []): array
    {
        return [
            'client_id' => $client->id,
            'item_id' => $item->id,
            'action' => 'add',
            'mode' => $stockPallet instanceof StockPallet ? 'existing' : 'new',
            'stock_pallet_id' => $stockPallet?->id,
            'lot' => $stockPallet?->lot ?? 'NO LOTE',
            'location_id' => $stockPallet?->location_id,
            'status' => $stockPallet?->status ?? StockPallet::STATUS_AVAILABLE,
            'stock_category' => $stockPallet?->stock_category ?? StockPallet::CATEGORY_IN_USE,
            'full_pallets' => 1,
            'units_per_pallet' => $stockPallet?->units_per_pallet ?: $item->units_per_pallet ?: 100,
            'peak_units' => 0,
            'note' => 'Nota interna de prueba',
            'confirmed' => '1',
            ...$overrides,
        ];
    }
}
