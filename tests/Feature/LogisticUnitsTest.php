<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\LogisticUnit;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsDispatches\StockDispatchAllocationService;
use App\Services\Stock\LogisticUnits;
use App\Services\Stock\StockBatchRelocationService;
use App\Support\Stock\PeakBreakdown;
use App\Support\Stock\StockPhysicalComposition;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LogisticUnitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
    }

    public function test_explicit_issue_is_idempotent_and_search_and_print_are_scoped(): void
    {
        $batch = $this->stock();
        $operator = $this->actor(Role::ALMACEN);
        $original = $batch->getRawOriginal();
        $this->assertDatabaseCount('logistic_units', 0);
        $key = (string) Str::uuid();
        $payload = ['operation_key' => $key, 'slot' => 1, 'observed' => '1',
            'composition_reference' => StockPhysicalComposition::fromStockPallet($batch)->reference];

        $this->actingAs($operator)->post(route('stock.logistic-units.store', $batch),
            array_replace($payload, ['composition_reference' => str_repeat('0', 64)]))
            ->assertSessionHasErrors('logistic_units');
        $this->post(route('stock.logistic-units.store', $batch), $payload)
            ->assertRedirect()->assertSessionHasNoErrors();
        $unit = LogisticUnit::query()->sole();
        $this->assertMatchesRegularExpression('/\A'.LogisticUnit::CODE_PATTERN.'\z/', $unit->code);
        $this->assertSame(25, $unit->quantity());
        $this->assertEquals($batch->shelf_life, $unit->contents['shelf_life']);
        $this->assertSame($original, $batch->fresh()->getRawOriginal());
        $this->post(route('stock.logistic-units.store', $batch), $payload)
            ->assertRedirect(route('traceability.logistic-units.show', $unit));
        $this->post(route('stock.logistic-units.store', $batch), array_replace($payload, ['operation_key' => (string) Str::uuid()]))
            ->assertSessionHasErrors('logistic_units');
        $this->assertDatabaseCount('logistic_units', 1);
        $this->assertDatabaseCount('logistic_unit_events', 1);
        $this->get(route('stock.logistic-units.index', $batch))->assertOk()->assertSeeText($unit->code);
        $this->get(route('traceability.logistic-units.label', $unit))->assertOk()->assertSeeText($unit->code)->assertSee('Code 39');

        $own = $this->actor(Role::CLIENTE, $batch->client_id);
        $other = $this->actor(Role::CLIENTE, Client::factory()->create()->id);
        $this->actingAs($own)->get(route('traceability.logistic-units.show', $unit))->assertOk()->assertSeeText($unit->code);
        $this->postJson(route('global-search.index'), ['q' => $unit->code])->assertOk()->assertJsonFragment(['label' => $unit->code]);
        $this->actingAs($other)->get(route('traceability.logistic-units.show', $unit))->assertNotFound();
        $this->postJson(route('global-search.index'), ['q' => $unit->code])->assertOk()->assertJsonMissing(['label' => $unit->code]);
        $this->post(route('stock.logistic-units.store', $batch), $payload)->assertForbidden();
    }

    public function test_regroup_and_physical_split_preserve_contents_and_historical_codes(): void
    {
        $batch = $this->stock();
        $operator = $this->actor(Role::ALMACEN);
        $service = app(LogisticUnits::class);
        $full = $service->issue($batch, 0, [], (string) Str::uuid(), $operator);
        $peak = $service->issue($batch, 1, [], (string) Str::uuid(), $operator);
        $group = $service->regroup($batch, [$full->code, $peak->code], false, (string) Str::uuid(), $operator)->sole();
        $this->assertSame(125, $group->quantity());
        $this->assertSame(LogisticUnit::RETIRED, $full->fresh()->status);
        $this->assertEqualsCanonicalizing([$full->code, $peak->code], $group->events()->sole()->detail['from']);
        $children = $service->regroup($batch, [$group->code], true, (string) Str::uuid(), $operator);
        $this->assertEqualsCanonicalizing([100, 25], $children->map->quantity()->all());
        $this->assertSame(LogisticUnit::RETIRED, $group->fresh()->status);
        $toDivide = $children->first(fn (LogisticUnit $child) => $child->quantity() === 100);
        $key = (string) Str::uuid();
        $result = $service->splitPiece($batch, $toDivide->code, 40, [], $key, $operator);
        $this->assertSame($result->modelKeys(), $service->splitPiece($batch, $toDivide->code, 40, [], $key, $operator)->modelKeys());
        $this->assertSame([40, 60], $result->map->quantity()->all());
        $this->assertSame(125, $batch->fresh()->quantity_units);
        $this->assertSame(0, $batch->fresh()->full_pallets);
        $this->assertSame(3, $batch->fresh()->peaks_count);
        $this->assertSame('2.00', $batch->fresh()->warehouse_pallets);
        $this->assertSame(0, InventoryMovement::query()->sole()->units_delta);
        $this->assertCount(7, LogisticUnit::query()->pluck('code')->unique());
    }

    public function test_a_full_position_can_be_split_after_ten_peaks_and_regrouped_without_changing_physical_stock(): void
    {
        $positions = array_fill(1, 10, 5);
        $batch = $this->stock([
            'quantity_units' => 150,
            'warehouse_pallets' => 3,
            ...PeakBreakdown::attributes($positions),
        ]);
        $operator = $this->actor(Role::ALMACEN);
        $service = app(LogisticUnits::class);
        $full = $service->issue($batch, 0, [], (string) Str::uuid(), $operator);
        $split = $service->splitPiece($batch, $full->code, 40, [], (string) Str::uuid(), $operator);
        $group = $service->regroup($batch, $split->pluck('code')->all(), false, (string) Str::uuid(), $operator)->sole();

        $this->assertSame(100, $group->quantity());
        $this->assertSame([11, 12], array_column($group->contents['pieces'], 'slot'));
        $this->assertSame($positions + [11 => 40, 12 => 60], $batch->fresh()->peakPositions());
        $this->assertSame(150, $batch->fresh()->quantity_units);
        $this->assertSame('3.00', $batch->fresh()->warehouse_pallets);
        $this->assertSame(LogisticUnit::RETIRED, $full->fresh()->status);
        $this->assertSame(0, InventoryMovement::query()->sole()->units_delta);
    }

    public function test_partial_shipment_requires_matching_label_and_preserves_other_stock_and_serials(): void
    {
        $batch = $this->stock(['units_per_pallet' => 2, 'quantity_units' => 3, 'peak_1' => 1, 'serial_tracked' => true]);
        $operator = $this->actor(Role::ALMACEN);
        $receiptId = DB::table('goods_receipts')->insertGetId(['client_id' => $batch->client_id, 'created_by' => $operator->id, 'status' => 'confirmed']);
        $lineId = DB::table('goods_receipt_lines')->insertGetId(['goods_receipt_id' => $receiptId, 'item_id' => $batch->item_id, 'quantity_units' => 3]);
        foreach (['0001', '0002', '0003'] as $serial) {
            DB::table('stock_serials')->insert([
                'item_id' => $batch->item_id, 'stock_pallet_id' => $batch->id, 'goods_receipt_line_id' => $lineId,
                'number' => $serial, 'number_key' => hash('sha256', $serial),
            ]);
        }
        $service = app(LogisticUnits::class);
        $full = $service->issue($batch, 0, ['0001', '0002'], (string) Str::uuid(), $operator);
        $peak = $service->issue($batch, 1, ['0003'], (string) Str::uuid(), $operator);
        $dispatch = GoodsDispatch::factory()->create(['client_id' => $batch->client_id]);
        $line = GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->create(['item_id' => $batch->item_id, 'units_per_pallet' => 2]);
        $allocation = $line->allocations()->create([
            'stock_pallet_id' => $batch->id, 'units_per_pallet' => 2, 'loaded_pallets' => 0, 'loaded_partial_units' => 1,
            'selected_peaks' => [['index' => 1, 'units' => 1]], 'serial_numbers' => ['0003'],
        ]);
        $apply = fn () => DB::transaction(fn () => app(StockDispatchAllocationService::class)->apply($dispatch, $operator));
        try {
            $apply();
            $this->fail('Se permitió retirar un pico identificado sin su matrícula.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('logistic_units', $exception->errors());
        }
        $this->assertSame(['0001', '0002', '0003'], $batch->serialNumbers());
        $allocation->update(['logistic_unit_codes' => [$peak->code]]);
        $apply();

        $this->assertSame(LogisticUnit::DISPATCHED, $peak->fresh()->status);
        $this->assertSame(LogisticUnit::ACTIVE, $full->fresh()->status);
        $this->assertSame(2, $batch->fresh()->quantity_units);
        $this->assertSame(1, $batch->fresh()->full_pallets);
        $this->assertSame('1.00', $batch->fresh()->warehouse_pallets);
        $this->assertSame(['0001', '0002'], $batch->serialNumbers());
        $this->assertSame([$peak->code], InventoryMovement::query()->sole()->metadata['logistic_unit_codes']);
        $this->assertSame('expedida', $peak->events()->latest('id')->firstOrFail()->event);
    }

    public function test_split_relocation_moves_the_same_pallet_code_and_conserves_quantities(): void
    {
        $batch = $this->stock();
        $operator = $this->actor(Role::ALMACEN);
        $unit = app(LogisticUnits::class)->issue($batch, 0, [], (string) Str::uuid(), $operator);
        $destination = Location::factory()->for(Warehouse::factory()->state(['client_id' => $batch->client_id]))->create();
        $result = DB::transaction(fn () => app(StockBatchRelocationService::class)->splitFullPallets($batch->id, [
            ['location' => $destination, 'pallets' => 1, 'error_key' => 'destination', 'logistic_unit_codes' => [$unit->code]],
        ]));

        $this->assertSame(25, $result['source']->quantity_units);
        $this->assertSame(100, $result['transfers'][0]['stock_pallet']->quantity_units);
        $this->assertSame($result['transfers'][0]['stock_pallet']->id, $unit->fresh()->stock_pallet_id);
        $this->assertEquals($batch->shelf_life, $unit->fresh()->contents['shelf_life']);
        $this->assertSame(125, (int) StockPallet::query()->where('item_id', $batch->item_id)->sum('quantity_units'));
    }

    private function stock(array $changes = []): StockPallet
    {
        $item = Item::factory()->create(['units_per_pallet' => 100]);

        return StockPallet::factory()->for($item)->create($changes + [
            'client_id' => $item->client_id, 'quantity_units' => 125, 'units_per_pallet' => 100, 'lot' => 'U034',
            'peak_1' => 25, 'warehouse_pallets' => 2, 'location_id' => null,
            'shelf_life' => ['expiry' => '2027-01-31', 'best_before' => 'unknown'],
        ])->fresh();
    }

    private function actor(string $role, ?int $clientId = null): User
    {
        return User::factory()->create(['role_id' => Role::query()->where('slug', $role)->valueOrFail('id'), 'client_id' => $clientId]);
    }
}
