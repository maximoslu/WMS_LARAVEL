<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StockRelocationTest extends TestCase
{
    use RefreshDatabase;

    private int $stockFixtureSequence = 0;

    public function test_internal_roles_can_view_stock_relocation_screen(): void
    {
        [$client, $item] = $this->stockFixture();

        foreach ([Role::SUPERADMIN, Role::ADMINISTRACION, Role::ALMACEN] as $roleSlug) {
            $this->actingAs($this->makeUserWithRole($roleSlug))
                ->get(route('stock.relocations.create', [
                    'client_id' => $client->id,
                    'item_id' => $item->id,
                ]))
                ->assertOk()
                ->assertSee('Reubicar stock')
                ->assertSee('Esta accion no modifica cantidades ni descuenta stock');
        }
    }

    public function test_cliente_cannot_view_or_execute_stock_relocation(): void
    {
        [$client, $item, $stockPallet, $source, $destination] = $this->stockFixture();
        $cliente = $this->makeUserWithRole(Role::CLIENTE, $client);

        $this->actingAs($cliente)
            ->get(route('stock.relocations.create'))
            ->assertForbidden();

        $this->actingAs($cliente)
            ->post(route('stock.relocations.store'), [
                'client_id' => $client->id,
                'item_id' => $item->id,
                'stock_pallet_id' => $stockPallet->id,
                'destination_location_id' => $destination->id,
            ])
            ->assertForbidden();

        $this->assertSame($source->id, $stockPallet->fresh()->location_id);
    }

    public function test_internal_user_can_relocate_stock_batch_without_changing_quantities(): void
    {
        [$client, $item, $stockPallet, $source, $destination] = $this->stockFixture([
            'lot' => 'LOT-REUBICAR',
            'quantity_units' => 2500,
            'units_per_pallet' => 1000,
            'full_pallets' => 2,
            'peaks_count' => 1,
            'warehouse_pallets' => 3,
            'peak_1' => 200,
            'additional_peaks' => [11 => 100, 25 => 200],
            'stock_category' => StockPallet::CATEGORY_BLOCKED,
            'status' => StockPallet::STATUS_BLOCKED,
        ]);
        $before = $stockPallet->only([
            'client_id', 'item_id', 'lot', 'quantity_units', 'units_per_pallet', 'full_pallets',
            'peaks_count', 'warehouse_pallets', 'peak_1', 'additional_peaks', 'stock_category', 'status', 'active',
        ]);

        $this->actingAs($this->makeUserWithRole(Role::ALMACEN))
            ->post(route('stock.relocations.store'), [
                'client_id' => $client->id,
                'item_id' => $item->id,
                'stock_pallet_id' => $stockPallet->id,
                'destination_location_id' => $destination->id,
            ])
            ->assertRedirect(route('stock.relocations.create', [
                'client_id' => $client->id,
                'item_id' => $item->id,
                'stock_pallet_id' => $stockPallet->id,
                'destination_location_id' => $destination->id,
            ]))
            ->assertSessionHas('status', 'Stock reubicado correctamente. Solo se ha cambiado la ubicacion fisica.');

        $fresh = $stockPallet->fresh();

        $this->assertSame($destination->id, $fresh->location_id);
        $this->assertSame($destination->code, $fresh->location_text);
        $this->assertNotSame($source->id, $fresh->location_id);
        $this->assertSame($before, $fresh->only(array_keys($before)));

        $movement = InventoryMovement::query()->latest('id')->firstOrFail();
        $this->assertSame(InventoryMovement::TRANSFER, $movement->movement_type);
        $this->assertSame($source->id, $movement->from_location_id);
        $this->assertSame($destination->id, $movement->to_location_id);
        $this->assertSame(0, $movement->units_delta);
        $this->assertSame(0, $movement->full_pallets_delta);
        $this->assertSame([1 => 200, 11 => 100, 25 => 200], $fresh->peakPositions());
        $this->assertSame(200, $movement->peaks_after[24]);
        $this->assertSame('0.00', (string) $movement->warehouse_pallets_delta);
    }

    public function test_capacity_is_rechecked_before_a_whole_relocation_and_exact_fit_preserves_the_stock(): void
    {
        [$client, $item, $batch, $source, $destination] = $this->stockFixture(['quantity_units' => 700]);
        StockPallet::factory()->for($item)->for($destination)->create([
            'client_id' => $client->id, 'lot' => 'EXISTENTE', 'quantity_units' => 400, 'units_per_pallet' => 100,
            'full_pallets' => 4, 'peak_1' => 0, 'peaks_count' => 0,
        ]);
        $setting = $this->productCapacity($destination, 1000);
        $payload = [
            'client_id' => $client->id, 'item_id' => $item->id,
            'stock_pallet_id' => $batch->id, 'destination_location_id' => $destination->id,
        ];
        $this->actingAs($this->makeUserWithRole(Role::ALMACEN));

        $this->post(route('stock.relocations.store'), $payload)->assertSessionHasErrors('destination_location_id');
        $this->assertSame($source->id, $batch->fresh()->location_id);
        $this->assertDatabaseCount('inventory_movements', 0);

        $setting->update(['version' => 2, 'facts' => ['product_units' => ['status' => 'accredited', 'value' => 1100]]]);
        $this->post(route('stock.relocations.store'), $payload)->assertSessionDoesntHaveErrors();
        $this->assertSame($destination->id, $batch->fresh()->location_id);
        $this->assertEquals(1100, $destination->stockPallets()->sum('quantity_units'));
        $this->assertDatabaseHas('inventory_movements', ['to_location_id' => $destination->id, 'units_delta' => 0]);

        $this->put(route('stock.batches.update', $batch), ['location_id' => $destination->id])->assertSessionDoesntHaveErrors();
        $this->assertEquals(1100, $destination->stockPallets()->sum('quantity_units'));
    }

    public function test_editing_a_unit_deficit_location_does_not_consume_capacity(): void
    {
        [$client, , $batch, , $destination] = $this->stockFixture([
            'quantity_units' => -5, 'units_per_pallet' => 0, 'full_pallets' => 0, 'warehouse_pallets' => 0,
        ]);
        $client->update(['allow_unit_stock_deficit' => true, 'merchandise_management_mode' => 'units']);
        $this->productCapacity($destination, 10);

        $this->actingAs($this->makeUserWithRole(Role::ALMACEN))
            ->put(route('stock.batches.update', $batch), ['location_id' => $destination->id])
            ->assertSessionDoesntHaveErrors();
        $this->assertSame($destination->id, $batch->fresh()->location_id);
        $this->assertSame(-5, $batch->fresh()->quantity_units);
        $this->assertSame(0, $destination->stockPallets()->withPhysicalStock()->count());
        $this->assertDatabaseHas('inventory_movements', ['to_location_id' => $destination->id, 'units_delta' => 0]);
    }

    public function test_a_saturated_destination_rolls_back_the_entire_split(): void
    {
        [$client, $item, $batch, $source, $free] = $this->stockFixture(['quantity_units' => 200]);
        $limited = $this->locationForClient($client, 'FIXTURE-LIMITED');
        $this->productCapacity($limited, 90);

        $this->actingAs($this->makeUserWithRole(Role::ALMACEN))
            ->post(route('stock.relocations.store'), [
                'client_id' => $client->id, 'item_id' => $item->id, 'stock_pallet_id' => $batch->id,
                'relocation_mode' => 'split',
                'allocations' => [
                    ['location_id' => $free->id, 'pallets' => 1],
                    ['location_id' => $limited->id, 'pallets' => 1],
                ],
            ])->assertSessionHasErrors('allocations.1.location_id');

        $this->assertSame($source->id, $batch->fresh()->location_id);
        $this->assertSame(200, (int) $batch->fresh()->quantity_units);
        $this->assertDatabaseCount('stock_pallets', 1);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    private function productCapacity(Location $location, int $limit): LocationCapacitySetting
    {
        return LocationCapacitySetting::query()->create([
            'location_id' => $location->id,
            'version' => 1,
            'facts' => ['product_units' => ['status' => 'accredited', 'value' => $limit]],
        ]);
    }

    public function test_internal_user_can_split_five_pallets_into_five_locations_without_changing_total_stock(): void
    {
        [$client, $item, $stockPallet, $source] = $this->stockFixture([
            'lot' => 'LOT-CINCO-HUECOS',
            'quantity_units' => 500,
            'units_per_pallet' => 100,
            'full_pallets' => 5,
            'peaks_count' => 0,
            'warehouse_pallets' => 5,
        ]);
        $destinations = collect(range(1, 5))
            ->map(fn (int $number): Location => $this->locationForClient($client, 'CHI-1-'.chr(64 + $number)));

        $this->actingAs($this->makeUserWithRole(Role::ALMACEN))
            ->post(route('stock.relocations.store'), [
                'client_id' => $client->id,
                'item_id' => $item->id,
                'stock_pallet_id' => $stockPallet->id,
                'relocation_mode' => 'split',
                'allocations' => $destinations
                    ->map(fn (Location $location): array => [
                        'location_id' => $location->id,
                        'pallets' => 1,
                    ])
                    ->all(),
            ])
            ->assertRedirect(route('stock.relocations.create', [
                'client_id' => $client->id,
                'item_id' => $item->id,
            ]))
            ->assertSessionHas('status', 'Reubicacion repartida correctamente: 5 palets en 5 ubicaciones. El stock total no ha cambiado.');

        $sourceStock = $stockPallet->fresh();
        $this->assertSame(0, $sourceStock->quantity_units);
        $this->assertSame(0, $sourceStock->full_pallets);
        $this->assertFalse($sourceStock->active);

        foreach ($destinations as $destination) {
            $this->assertDatabaseHas('stock_pallets', [
                'client_id' => $client->id,
                'item_id' => $item->id,
                'location_id' => $destination->id,
                'lot' => 'LOT-CINCO-HUECOS',
                'quantity_units' => 100,
                'units_per_pallet' => 100,
                'full_pallets' => 1,
                'active' => true,
            ]);
        }

        $activeStock = StockPallet::query()
            ->where('item_id', $item->id)
            ->where('active', true)
            ->get();
        $this->assertSame(500, $activeStock->sum('quantity_units'));
        $this->assertSame(5, $activeStock->sum('full_pallets'));
        $this->assertSame(5, $activeStock->count());

        $movements = InventoryMovement::query()
            ->where('movement_type', InventoryMovement::TRANSFER)
            ->orderBy('id')
            ->get();
        $this->assertCount(5, $movements);
        $this->assertSame(1, $movements->pluck('correlation_id')->unique()->count());
        $this->assertTrue($movements->every(fn (InventoryMovement $movement): bool => (int) $movement->from_location_id === (int) $source->id
            && (int) $movement->units_delta === 0
            && (int) $movement->full_pallets_delta === 0
            && (float) $movement->warehouse_pallets_delta === 0.0
        ));
        $this->assertEqualsCanonicalizing(
            $destinations->pluck('id')->all(),
            $movements->pluck('to_location_id')->all(),
        );
        $this->assertSame(1, AuditLog::query()->where('event', 'stock_batch_split_relocated')->count());
    }

    public function test_partial_split_leaves_unassigned_pallets_and_peaks_at_source(): void
    {
        [$client, $item, $stockPallet, $source, $firstDestination] = $this->stockFixture([
            'lot' => 'LOT-PARCIAL',
            'quantity_units' => 525,
            'units_per_pallet' => 100,
            'full_pallets' => 5,
            'peaks_count' => 1,
            'warehouse_pallets' => 6,
            'peak_1' => 25,
        ]);
        $secondDestination = $this->locationForClient($client, 'CHI-PARCIAL-2');

        $this->actingAs($this->makeUserWithRole(Role::ALMACEN))
            ->post(route('stock.relocations.store'), [
                'client_id' => $client->id,
                'item_id' => $item->id,
                'stock_pallet_id' => $stockPallet->id,
                'relocation_mode' => 'split',
                'allocations' => [
                    ['location_id' => $firstDestination->id, 'pallets' => 2],
                    ['location_id' => $secondDestination->id, 'pallets' => 1],
                ],
            ])
            ->assertRedirect();

        $sourceStock = $stockPallet->fresh();
        $this->assertTrue($sourceStock->active);
        $this->assertSame($source->id, $sourceStock->location_id);
        $this->assertSame(225, $sourceStock->quantity_units);
        $this->assertSame(2, $sourceStock->full_pallets);
        $this->assertSame(1, $sourceStock->peaks_count);
        $this->assertSame(25, $sourceStock->peak_1);
        $this->assertSame('3.00', (string) $sourceStock->warehouse_pallets);

        $this->assertDatabaseHas('stock_pallets', [
            'item_id' => $item->id,
            'location_id' => $firstDestination->id,
            'quantity_units' => 200,
            'full_pallets' => 2,
        ]);
        $this->assertDatabaseHas('stock_pallets', [
            'item_id' => $item->id,
            'location_id' => $secondDestination->id,
            'quantity_units' => 100,
            'full_pallets' => 1,
        ]);

        $activeStock = StockPallet::query()->where('item_id', $item->id)->where('active', true)->get();
        $this->assertSame(525, $activeStock->sum('quantity_units'));
        $this->assertSame(5, $activeStock->sum('full_pallets'));
        $this->assertSame(1, $activeStock->sum('peaks_count'));
        $this->assertSame(2, InventoryMovement::query()->where('movement_type', InventoryMovement::TRANSFER)->count());
    }

    public function test_split_merges_into_an_existing_compatible_destination_batch(): void
    {
        [$client, $item, $stockPallet, , $destination] = $this->stockFixture([
            'lot' => 'LOT-MERGE-DESTINO',
            'quantity_units' => 500,
            'units_per_pallet' => 100,
            'full_pallets' => 5,
            'warehouse_pallets' => 5,
        ]);
        $destinationStock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'location_id' => $destination->id,
            'lot' => 'LOT-MERGE-DESTINO',
            'quantity_units' => 200,
            'units_per_pallet' => 100,
            'full_pallets' => 2,
            'peaks_count' => 0,
            'warehouse_pallets' => 2,
            'peak_1' => 0,
            'status' => $stockPallet->status,
            'stock_category' => $stockPallet->stock_category,
            'active' => true,
        ]);

        $this->actingAs($this->makeUserWithRole(Role::ALMACEN))
            ->post(route('stock.relocations.store'), [
                'client_id' => $client->id,
                'item_id' => $item->id,
                'stock_pallet_id' => $stockPallet->id,
                'relocation_mode' => 'split',
                'allocations' => [
                    ['location_id' => $destination->id, 'pallets' => 2],
                ],
            ])
            ->assertRedirect();

        $this->assertSame(300, $stockPallet->fresh()->quantity_units);
        $this->assertSame(3, $stockPallet->fresh()->full_pallets);
        $this->assertSame(400, $destinationStock->fresh()->quantity_units);
        $this->assertSame(4, $destinationStock->fresh()->full_pallets);
        $this->assertSame(1, StockPallet::query()
            ->where('item_id', $item->id)
            ->where('location_id', $destination->id)
            ->where('active', true)
            ->count());
        $this->assertSame(700, (int) StockPallet::query()->where('item_id', $item->id)->where('active', true)->sum('quantity_units'));
    }

    public function test_split_rejects_more_pallets_than_available_duplicate_destinations_and_source_location(): void
    {
        [$client, $item, $stockPallet, $source, $destination] = $this->stockFixture([
            'quantity_units' => 500,
            'units_per_pallet' => 100,
            'full_pallets' => 5,
            'warehouse_pallets' => 5,
        ]);
        $user = $this->makeUserWithRole(Role::ALMACEN);
        $base = [
            'client_id' => $client->id,
            'item_id' => $item->id,
            'stock_pallet_id' => $stockPallet->id,
            'relocation_mode' => 'split',
        ];

        $this->actingAs($user)
            ->post(route('stock.relocations.store'), [
                ...$base,
                'allocations' => [['location_id' => $destination->id, 'pallets' => 6]],
            ])
            ->assertSessionHasErrors('allocations');

        $this->actingAs($user)
            ->post(route('stock.relocations.store'), [
                ...$base,
                'allocations' => [
                    ['location_id' => $destination->id, 'pallets' => 1],
                    ['location_id' => $destination->id, 'pallets' => 1],
                ],
            ])
            ->assertSessionHasErrors('allocations.1.location_id');

        $this->actingAs($user)
            ->post(route('stock.relocations.store'), [
                ...$base,
                'allocations' => [['location_id' => $source->id, 'pallets' => 1]],
            ])
            ->assertSessionHasErrors('allocations.0.location_id');

        $this->assertSame(500, $stockPallet->fresh()->quantity_units);
        $this->assertSame(5, $stockPallet->fresh()->full_pallets);
        $this->assertSame(0, InventoryMovement::query()->where('movement_type', InventoryMovement::TRANSFER)->count());
    }

    public function test_relocation_screen_offers_multiple_destinations_and_preserves_whole_batch_mode(): void
    {
        [$client, $item, $stockPallet] = $this->stockFixture([
            'quantity_units' => 500,
            'units_per_pallet' => 100,
            'full_pallets' => 5,
        ]);

        $this->actingAs($this->makeUserWithRole(Role::ALMACEN))
            ->get(route('stock.relocations.create', [
                'client_id' => $client->id,
                'item_id' => $item->id,
                'stock_pallet_id' => $stockPallet->id,
            ]))
            ->assertOk()
            ->assertSee('Repartir palets completos')
            ->assertSee('Añadir otro destino')
            ->assertSee('Los palets que no asignes se quedan en la ubicacion actual.')
            ->assertSee('name="allocations[0][location_id]"', false)
            ->assertSee('name="allocations[0][pallets]"', false)
            ->assertSee('data-full-pallets="5"', false)
            ->assertSee('Mover partida completa');
    }

    public function test_relocation_rejects_a_compatible_batch_already_at_destination(): void
    {
        [$client, $item, $stockPallet, $source, $destination] = $this->stockFixture([
            'lot' => 'LOT-COLLISION',
            'quantity_units' => 500,
            'units_per_pallet' => 100,
        ]);
        $destinationStock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'location_id' => $destination->id,
            'lot' => 'LOT-COLLISION',
            'quantity_units' => 200,
            'units_per_pallet' => 100,
            'status' => $stockPallet->status,
            'stock_category' => $stockPallet->stock_category,
            'active' => true,
        ]);

        $this->actingAs($this->makeUserWithRole(Role::ALMACEN))
            ->post(route('stock.relocations.store'), [
                'client_id' => $client->id,
                'item_id' => $item->id,
                'stock_pallet_id' => $stockPallet->id,
                'destination_location_id' => $destination->id,
            ])
            ->assertSessionHasErrors('destination_location_id');

        $this->assertSame($source->id, $stockPallet->fresh()->location_id);
        $this->assertSame($destination->id, $destinationStock->fresh()->location_id);
        $this->assertSame(0, InventoryMovement::query()->where('movement_type', InventoryMovement::TRANSFER)->count());
    }

    public function test_same_location_is_rejected(): void
    {
        [$client, $item, $stockPallet, $source] = $this->stockFixture();

        $this->actingAs($this->makeUserWithRole(Role::ALMACEN))
            ->from(route('stock.relocations.create', [
                'client_id' => $client->id,
                'item_id' => $item->id,
            ]))
            ->post(route('stock.relocations.store'), [
                'client_id' => $client->id,
                'item_id' => $item->id,
                'stock_pallet_id' => $stockPallet->id,
                'destination_location_id' => $source->id,
            ])
            ->assertRedirect(route('stock.relocations.create', [
                'client_id' => $client->id,
                'item_id' => $item->id,
            ]))
            ->assertSessionHasErrors('destination_location_id');
    }

    public function test_stock_from_another_client_is_rejected(): void
    {
        [$client, $item] = $this->stockFixture();
        [$otherClient, $otherItem, $otherStock, , $destination] = $this->stockFixture();

        $this->actingAs($this->makeUserWithRole(Role::ALMACEN))
            ->post(route('stock.relocations.store'), [
                'client_id' => $client->id,
                'item_id' => $item->id,
                'stock_pallet_id' => $otherStock->id,
                'destination_location_id' => $destination->id,
            ])
            ->assertSessionHasErrors('stock_pallet_id');

        $this->assertSame($otherClient->id, $otherStock->fresh()->client_id);
        $this->assertSame($otherItem->id, $otherStock->fresh()->item_id);
    }

    public function test_inactive_or_incompatible_destination_is_rejected(): void
    {
        [$client, $item, $stockPallet] = $this->stockFixture();
        $inactive = $this->locationForClient($client, 'INACT-01', false);
        $inactiveWarehouse = Warehouse::factory()->inactive()->create([
            'client_id' => $client->id,
        ]);
        $locationInInactiveWarehouse = Location::factory()->create([
            'warehouse_id' => $inactiveWarehouse->id,
            'code' => 'WH-OFF-01',
            'active' => true,
        ]);
        $otherClient = Client::factory()->create(['active' => true]);
        $foreign = $this->locationForClient($otherClient, 'FOREIGN-01');

        foreach ([$inactive, $locationInInactiveWarehouse, $foreign] as $destination) {
            $this->actingAs($this->makeUserWithRole(Role::ALMACEN))
                ->post(route('stock.relocations.store'), [
                    'client_id' => $client->id,
                    'item_id' => $item->id,
                    'stock_pallet_id' => $stockPallet->id,
                    'destination_location_id' => $destination->id,
                ])
                ->assertSessionHasErrors('destination_location_id');
        }
    }

    public function test_multiple_batches_require_selecting_a_specific_stock_batch(): void
    {
        [$client, $item, $firstStock] = $this->stockFixture(['lot' => 'LOTE-A']);
        $secondLocation = $this->locationForClient($client, 'SRC-EXTRA');
        $destination = $this->locationForClient($client, 'DEST-02');
        StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'location_id' => $secondLocation->id,
            'lot' => 'LOTE-B',
            'quantity_units' => 700,
            'units_per_pallet' => 100,
            'full_pallets' => 7,
        ]);

        $this->actingAs($this->makeUserWithRole(Role::ALMACEN))
            ->get(route('stock.relocations.create', [
                'client_id' => $client->id,
                'item_id' => $item->id,
            ]))
            ->assertOk()
            ->assertSee('Selecciona la partida concreta')
            ->assertSee('LOTE-A')
            ->assertSee('LOTE-B')
            ->assertSee('name="stock_pallet_id"', false);

        $this->actingAs($this->makeUserWithRole(Role::ALMACEN))
            ->post(route('stock.relocations.store'), [
                'client_id' => $client->id,
                'item_id' => $item->id,
                'destination_location_id' => $destination->id,
            ])
            ->assertSessionHasErrors('stock_pallet_id');

        $this->assertNotSame($destination->id, $firstStock->fresh()->location_id);
    }

    public function test_screen_shows_current_and_destination_locations(): void
    {
        [$client, $item, $stockPallet, $source, $destination] = $this->stockFixture([
            'lot' => 'LOTE-VISIBLE',
            'quantity_units' => 1250,
            'units_per_pallet' => 1000,
            'full_pallets' => 1,
            'peaks_count' => 1,
            'peak_1' => 250,
        ]);

        $this->actingAs($this->makeUserWithRole(Role::ALMACEN))
            ->get(route('stock.relocations.create', [
                'client_id' => $client->id,
                'item_id' => $item->id,
                'stock_pallet_id' => $stockPallet->id,
                'destination_location_id' => $destination->id,
            ]))
            ->assertOk()
            ->assertSee('Resumen de reubicacion')
            ->assertSee('Partida concreta')
            ->assertSee('#'.$stockPallet->id)
            ->assertSee('Ubicacion actual')
            ->assertSee($source->loadMissing('warehouse')->fullDisplayLabel())
            ->assertSee('Ubicacion destino')
            ->assertSee($destination->loadMissing('warehouse')->fullDisplayLabel())
            ->assertSee('1 pallets')
            ->assertSee('1 picos')
            ->assertSee('250 uds pico')
            ->assertSee('1.250 uds')
            ->assertSee('LOTE-VISIBLE')
            ->assertSee('Reubicar');
    }

    public function test_each_batch_shows_current_location_and_destination_select_hides_duplicates(): void
    {
        [$client, $item, , $source] = $this->stockFixture(['lot' => 'LOTE-A']);
        $secondLocation = $this->locationForClient($client, 'SRC-02');
        StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'location_id' => $secondLocation->id,
            'lot' => 'LOTE-B',
            'quantity_units' => 800,
            'units_per_pallet' => 100,
        ]);

        $warehouse = Warehouse::factory()->create([
            'client_id' => $client->id,
            'code' => 'QA-REUBICACION',
            'name' => 'NAVE DE REUBICACION FICTICIA',
            'active' => true,
        ]);
        $canonicalDestination = Location::factory()->create([
            'warehouse_id' => $warehouse->id,
            'code' => '11',
            'name' => 'Calle 11',
            'active' => true,
        ]);
        $duplicateDestinationId = DB::table('locations')->insertGetId([
            'warehouse_id' => $warehouse->id,
            'code' => 'Calle 11',
            'name' => 'Duplicada historica',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($this->makeUserWithRole(Role::ALMACEN))
            ->get(route('stock.relocations.create', [
                'client_id' => $client->id,
                'item_id' => $item->id,
            ]))
            ->assertOk()
            ->assertSee('Ubicacion actual: '.$source->loadMissing('warehouse')->fullDisplayLabel())
            ->assertSee('Ubicacion actual: '.$secondLocation->loadMissing('warehouse')->fullDisplayLabel())
            ->assertSee('Partida #');

        $document = new \DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $destinationOptions = (new \DOMXPath($document))->query('//option[@data-location-key]');
        $destinationIds = array_map(fn (\DOMElement $option): string => $option->getAttribute('value'), iterator_to_array($destinationOptions));
        $this->assertContains((string) $canonicalDestination->id, $destinationIds);
        $this->assertNotContains((string) $duplicateDestinationId, $destinationIds);

        $this->assertSame(3, substr_count($response->getContent(), 'NAVE DE REUBICACION FICTICIA - Calle 11'));
    }

    public function test_duplicate_non_canonical_destination_is_rejected_on_submit(): void
    {
        [$client, $item, $stockPallet] = $this->stockFixture();
        $warehouse = Warehouse::factory()->create([
            'client_id' => $client->id,
            'code' => '38',
            'name' => 'NAVE 38',
            'active' => true,
        ]);
        Location::factory()->create([
            'warehouse_id' => $warehouse->id,
            'code' => '14',
            'active' => true,
        ]);
        $duplicateDestinationId = DB::table('locations')->insertGetId([
            'warehouse_id' => $warehouse->id,
            'code' => 'Calle 14',
            'name' => 'Duplicada historica',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->makeUserWithRole(Role::ALMACEN))
            ->post(route('stock.relocations.store'), [
                'client_id' => $client->id,
                'item_id' => $item->id,
                'stock_pallet_id' => $stockPallet->id,
                'destination_location_id' => $duplicateDestinationId,
            ])
            ->assertSessionHasErrors('destination_location_id');
    }

    public function test_relocation_form_disables_the_current_location_and_keeps_the_same_code_in_another_warehouse(): void
    {
        [$client, $item, $stockPallet, $source] = $this->stockFixture();
        $otherWarehouse = Warehouse::factory()->for($client)->create(['code' => 'WH-OTRO-FIXTURE']);
        $sameCode = Location::factory()->for($otherWarehouse)->create(['code' => $source->code, 'active' => true]);
        $originKey = $source->warehouse_id.':'.$source->code;
        $otherKey = $sameCode->warehouse_id.':'.$sameCode->code;

        $this->actingAs($this->makeUserWithRole(Role::ALMACEN))->get(route('stock.relocations.create', [
            'client_id' => $client->id, 'item_id' => $item->id, 'stock_pallet_id' => $stockPallet->id,
            'destination_location_id' => $source->id,
        ]))->assertOk()
            ->assertSee('data-origin-location-key="'.$originKey.'"', false)
            ->assertSee('data-location-key="'.$originKey.'" disabled', false)
            ->assertSee('data-location-key="'.$otherKey.'"', false)
            ->assertDontSee('data-location-key="'.$otherKey.'" disabled', false);
    }

    public function test_equivalent_warehouse_destination_is_hidden_and_rejected_on_submit(): void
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
        $canonicalDestination = Location::factory()->create([
            'warehouse_id' => $canonicalWarehouse->id,
            'code' => '15',
            'name' => 'Calle 15',
            'active' => true,
        ]);
        $duplicateDestination = Location::factory()->create([
            'warehouse_id' => $duplicateWarehouse->id,
            'code' => '15',
            'name' => 'Calle 15',
            'active' => true,
        ]);

        $content = $this->actingAs($this->makeUserWithRole(Role::ALMACEN))
            ->get(route('stock.relocations.create', [
                'client_id' => $client->id,
                'item_id' => $item->id,
            ]))
            ->assertOk()
            ->assertSee('value="'.$canonicalDestination->id.'"', false)
            ->getContent();

        $this->assertDoesNotMatchRegularExpression('/<option[^>]+value="'.$duplicateDestination->id.'"[^>]*>\s*NAVE 38 - Calle 15\s*<\/option>/s', $content);
        $this->assertSame(3, substr_count($content, 'NAVE 38 - Calle 15'));

        $this->actingAs($this->makeUserWithRole(Role::ALMACEN))
            ->post(route('stock.relocations.store'), [
                'client_id' => $client->id,
                'item_id' => $item->id,
                'stock_pallet_id' => $stockPallet->id,
                'destination_location_id' => $duplicateDestination->id,
            ])
            ->assertSessionHasErrors('destination_location_id');

        $this->assertNotSame($duplicateDestination->id, $stockPallet->fresh()->location_id);
    }

    public function test_stock_navigation_exposes_relocation_for_internal_roles_only(): void
    {
        [$client] = $this->stockFixture();

        $this->actingAs($this->makeUserWithRole(Role::ALMACEN))
            ->get(route('stock.index', ['client_id' => $client->id]))
            ->assertOk()
            ->assertSee(route('stock.relocations.create', ['client_id' => $client->id]), false)
            ->assertSee('Reubicar');

        $this->actingAs($this->makeUserWithRole(Role::CLIENTE, $client))
            ->get(route('stock.index'))
            ->assertOk()
            ->assertDontSee(route('stock.relocations.create'), false)
            ->assertDontSee('Reubicar');
    }

    /** @param array<string, mixed> $stockOverrides */
    private function stockFixture(array $stockOverrides = []): array
    {
        $this->seed(RoleSeeder::class);

        $fixtureSequence = ++$this->stockFixtureSequence;

        $client = Client::factory()->create(['active' => true]);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => sprintf('SKU-REUBICAR-FIXTURE-%02d', $fixtureSequence),
            'description' => 'Articulo para reubicar',
            'units_per_pallet' => 100,
        ]);
        $source = $this->locationForClient($client, sprintf('FIXTURE-SRC-%02d', $fixtureSequence));
        $destination = $this->locationForClient($client, sprintf('FIXTURE-DST-%02d', $fixtureSequence));
        $stockPallet = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'location_id' => $source->id,
            'lot' => 'LOT-BASE',
            'quantity_units' => 1200,
            'units_per_pallet' => 100,
            'full_pallets' => 12,
            'peaks_count' => 0,
            'warehouse_pallets' => 12,
            'peak_1' => 0,
            'stock_category' => StockPallet::CATEGORY_IN_USE,
            'status' => StockPallet::STATUS_AVAILABLE,
            'active' => true,
            ...$stockOverrides,
        ]);

        return [$client, $item, $stockPallet, $source, $destination];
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
            'client_id' => $client?->id,
        ]);
    }
}
