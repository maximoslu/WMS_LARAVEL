<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\Locations\Pilot\GuidedPilotTransfer;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\PilotScenario;
use Tests\TestCase;

final class PilotLocationProtectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_perimeter_preserves_historical_stock_writes(): void
    {
        $this->assertDatabaseCount('pilot_protected_locations', 0);
        $batch = StockPallet::factory()->create();
        DB::table('stock_pallets')->where('id', $batch->id)->update(['quantity_units' => 113]);
        $this->assertSame(113, $batch->fresh()->quantity_units);
        DB::table('stock_pallets')->where('id', $batch->id)->delete();
        $this->assertDatabaseMissing('stock_pallets', ['id' => $batch->id]);
    }

    public function test_historical_and_bulk_writes_are_rejected_on_either_end_with_atomic_rollback(): void
    {
        ['batch' => $batch, 'origin' => $origin, 'destination' => $destination, 'item' => $item, 'warehouse' => $warehouse] = PilotScenario::create();
        $outside = Location::factory()->for($warehouse)->create(['code' => 'LAB-FUERA']);
        $unprotected = PilotScenario::batch($item, $outside);
        $data = $batch->getAttributes();
        unset($data['id']);
        $data['location_id'] = $destination->id;

        $this->protected(fn () => StockPallet::query()->whereKey($batch->id)->update(['quantity_units' => 99]));
        $this->protected(fn () => DB::table('stock_pallets')->where('id', $batch->id)->update(['location_id' => $outside->id]));
        $this->protected(fn () => DB::table('stock_pallets')->where('id', $unprotected->id)->update(['location_id' => $destination->id]));
        $this->protected(fn () => DB::table('stock_pallets')->where('id', $batch->id)->delete());
        $this->protected(fn () => DB::table('stock_pallets')->insert($data));
        $this->protected(fn () => DB::table('stock_pallets')->whereIn('id', [$unprotected->id, $batch->id])->update(['active' => false]));
        $this->protected(fn () => DB::table('stock_serials')->insert([
            'item_id' => $item->id, 'stock_pallet_id' => $batch->id, 'goods_receipt_line_id' => 1,
            'number' => 'LAB', 'number_key' => hash('sha256', 'LAB'),
        ]));
        $this->protected(fn () => DB::table('logistic_units')->insert([
            'client_id' => $item->client_id, 'stock_pallet_id' => $batch->id, 'code' => 'LAB-SSCC',
            'status' => 'active', 'kind' => 'pallet', 'contents' => '{}', 'operation_key' => (string) Str::uuid(),
            'operation_index' => 0, 'operation_fingerprint' => str_repeat('a', 64),
        ]));
        $this->assertSame($origin->id, $batch->fresh()->location_id);
        $this->assertSame(100, $batch->fresh()->quantity_units);
        $this->assertTrue($unprotected->fresh()->active);
    }

    public function test_receipt_confirmation_and_http_location_edit_cannot_bypass_protection(): void
    {
        ['client' => $client, 'item' => $item, 'actor' => $actor, 'batch' => $batch, 'destination' => $destination] = PilotScenario::create();
        $receipt = GoodsReceipt::factory()->for($client)->create(['status' => GoodsReceipt::STATUS_DRAFT]);
        GoodsReceiptLine::factory()->for($receipt)->for($item)->for($destination)->create([
            'quantity_units' => 12, 'units_per_pallet' => 100, 'pallet_count' => 0, 'pico_units' => 12,
            'lot' => 'LAB-ALBARAN', 'sku' => $item->sku, 'description' => $item->description,
        ]);

        $this->protected(fn () => app(GoodsReceiptConfirmationService::class)->confirm($receipt, $actor));
        $this->assertSame(GoodsReceipt::STATUS_DRAFT, $receipt->fresh()->status);
        $this->assertDatabaseCount('inventory_movements', 0);

        $this->actingAs($actor)->putJson(route('stock.batches.update', $batch), ['location_id' => $destination->id])
            ->assertConflict()->assertJsonPath('message', 'La ubicación pertenece al perímetro protegido del piloto.');
    }

    public function test_admin_metadata_and_parent_cascades_are_guarded_by_id_and_other_warehouses_remain_writable(): void
    {
        ['client' => $client, 'item' => $item, 'warehouse' => $warehouse, 'destination' => $destination] = PilotScenario::create();
        $foreign = Client::factory()->create();
        $parallelWarehouse = Warehouse::factory()->for($foreign)->create();
        $parallel = Location::factory()->for($parallelWarehouse)->create(['code' => $destination->code]);
        $foreignItem = Item::factory()->for($foreign)->create();
        $outside = PilotScenario::batch($foreignItem, $parallel);

        $this->protected(fn () => DB::table('locations')->where('id', $destination->id)->update(['active' => false]));
        $this->protected(fn () => DB::table('locations')->where('id', $destination->id)->delete());
        $this->protected(fn () => DB::table('warehouses')->where('id', $warehouse->id)->update(['client_id' => $foreign->id]));
        $this->protected(fn () => DB::table('clients')->where('id', $client->id)->update(['active' => false]));
        $this->protected(fn () => DB::table('items')->where('id', $item->id)->delete());
        $this->protected(fn () => DB::table('location_capacity_settings')->where('location_id', $destination->id)->update(['version' => 2]));
        $this->protected(fn () => DB::table('pilot_protected_locations')->where('location_id', $destination->id)->delete());
        $this->protected(fn () => DB::table('stock_pallets')->where('id', $outside->id)->update(['location_id' => $destination->id]));
        DB::table('stock_pallets')->where('id', $outside->id)->update(['quantity_units' => 97]);
        $this->assertSame(97, $outside->fresh()->quantity_units);
        $this->assertSame($parallel->id, $outside->fresh()->location_id);
    }

    public function test_authorized_move_replays_one_movement_and_rolls_back_with_the_callers_step(): void
    {
        ['actor' => $actor, 'batch' => $batch, 'origin' => $origin, 'destination' => $destination, 'orders' => [$order]] = PilotScenario::create();
        DB::beginTransaction();
        try {
            $this->confirm($actor, $order);
            $this->assertSame($destination->id, $batch->fresh()->location_id);
        } finally {
            DB::rollBack();
        }
        $this->assertSame($origin->id, $batch->fresh()->location_id);
        $this->assertDatabaseCount('inventory_movements', 0);

        $movement = DB::transaction(fn () => $this->confirm($actor, $order));
        $replay = DB::transaction(fn () => $this->confirm($actor, $order));
        $this->assertSame($movement->id, $replay->id);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseHas('inventory_movements', [
            'id' => $movement->id, 'movement_type' => InventoryMovement::TRANSFER, 'units_delta' => 0,
            'from_location_id' => $origin->id, 'to_location_id' => $destination->id,
        ]);
        $this->assertSame(100, $batch->fresh()->quantity_units);
        $this->assertDatabaseHas('pilot_guided_moves', ['inventory_movement_id' => $movement->id, 'writer_connection' => null]);
        $this->protected(fn () => DB::table('stock_pallets')->where('id', $batch->id)->update(['quantity_units' => 60]));
    }

    public function test_guided_writer_rejects_wrong_session_foreign_actor_and_exhausted_capacity(): void
    {
        ['actor' => $actor, 'orders' => [$first, $second]] = PilotScenario::create(2);
        $foreignActor = User::factory()->create(['role_id' => $actor->role_id]);

        $this->rejected(fn () => DB::transaction(fn () => $this->confirm($foreignActor, $first)), 404);
        $this->rejected(fn () => DB::transaction(fn () => $this->confirm($actor, array_replace($first, ['session' => 'otra sesión']))), 409);
        DB::transaction(fn () => $this->confirm($actor, $first));
        $this->rejected(fn () => DB::transaction(fn () => $this->confirm($actor, array_replace($first, ['operation' => (string) Str::uuid()]))), 409);
        $this->rejected(fn () => DB::transaction(fn () => $this->confirm($actor, $second)), 409);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseHas('pilot_guided_moves', ['operational_task_step_id' => $second['step'], 'operation_key' => null]);
    }

    public function test_permit_cannot_change_composition_and_a_task_cannot_move_across_warehouses(): void
    {
        ['client' => $client, 'actor' => $actor, 'batch' => $batch, 'destination' => $destination, 'orders' => [$order]] = PilotScenario::create();
        $connection = DB::getDriverName() === 'mysql' ? DB::scalar('SELECT CONNECTION_ID()') : 0;
        $intent = DB::table('pilot_guided_moves')->where('operational_task_step_id', $order['step']);
        $intent->update(['operation_key' => $order['operation'], 'writer_connection' => $connection]);
        $this->protected(fn () => DB::table('stock_pallets')->where('id', $batch->id)->update([
            'location_id' => $destination->id, 'location_text' => $destination->code, 'quantity_units' => 101,
        ]));
        $intent->update(['operation_key' => null, 'writer_connection' => null]);

        $otherWarehouse = Warehouse::factory()->for($client)->create(['code' => 'PILOT-OTHER']);
        OperationalTaskScope::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $otherWarehouse->id, 'user_id' => $actor->id, 'enabled' => true,
        ]);
        OperationalTask::query()->whereKey($order['task'])->update(['warehouse_id' => $otherWarehouse->id]);
        $this->rejected(fn () => DB::transaction(fn () => $this->confirm($actor, $order)), 404);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    private function confirm(User $actor, array $order): InventoryMovement
    {
        return app(GuidedPilotTransfer::class)->confirm($actor, $order['task'], $order['step'], $order['assignment'], $order['session'], $order['operation']);
    }

    private function protected(callable $action): void
    {
        try {
            $action();
            self::fail('La escritura ajena tenía que rechazarse.');
        } catch (QueryException $exception) {
            self::assertStringContainsString('WMS_PILOT_LOCATION_PROTECTED', $exception->getPrevious()->getMessage());
        }
    }

    private function rejected(callable $action, int $status): void
    {
        try {
            $action();
            self::fail('La confirmación tenía que rechazarse.');
        } catch (HttpExceptionInterface $exception) {
            self::assertSame($status, $exception->getStatusCode());
        }
    }
}
