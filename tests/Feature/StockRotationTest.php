<?php

namespace Tests\Feature;

use App\Enums\StockRotationPolicy;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\Stock\LogisticUnits;
use App\Services\Stock\StockReservations;
use App\Services\Stock\StockRotation;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class StockRotationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
    }

    public function test_fifo_and_fefo_prefer_received_and_expiry_dates_with_deterministic_ties_and_unknown_last(): void
    {
        [$client, $item, $dispatch, $line] = $this->operation(StockRotationPolicy::Fifo);
        $old = $this->batch($item, 9);
        $sameExpiryFirst = $this->batch($item, 6, 3);
        $sameExpirySecond = $this->batch($item, 6, 3);
        $new = $this->batch($item, 1, 1);
        $this->batch($item, 15, -1);
        $this->batch($item, 20, 1, ['status' => StockPallet::STATUS_BLOCKED]);

        $rotation = app(StockRotation::class);
        $this->assertSame([$old->id, $sameExpiryFirst->id, $sameExpirySecond->id, $new->id], $rotation->options($dispatch)[$line->id]->pluck('batch.id')->all());

        $client->update(['stock_rotation_policy' => StockRotationPolicy::Fefo]);
        $this->assertSame([$new->id, $sameExpiryFirst->id, $sameExpirySecond->id, $old->id], $rotation->options($dispatch->fresh())[$line->id]->pluck('batch.id')->all());
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_exception_requires_administration_and_records_proposed_selected_reason_and_actor_once(): void
    {
        [, $item, $dispatch, $line] = $this->operation(StockRotationPolicy::Fifo);
        $old = $this->batch($item, 9);
        $new = $this->batch($item, 1);
        $warehouse = $this->actor(Role::ALMACEN);
        $admin = $this->actor(Role::ADMINISTRACION);
        $url = route('dispatches.confirm-loading', $dispatch);
        $payload = ['lines' => [['line_id' => $line->id, 'stock_pallet_id' => $new->id, 'loaded_quantity' => 1]]];

        $this->actingAs($warehouse)->get(route('dispatches.show', $dispatch))->assertOk()->assertSeeText('Propuesta FIFO');
        $this->patch($url, [...$payload, 'stock_rotation_reason' => 'Acceso de muelle'])
            ->assertSessionHasErrors('stock_rotation');
        $this->actingAs($admin)->patch($url, $payload)->assertSessionHasErrors('stock_rotation');

        $this->patch($url, [...$payload, 'stock_rotation_reason' => 'Acceso de muelle'])->assertSessionHasNoErrors();
        $this->patch($url, [...$payload, 'stock_rotation_reason' => 'Acceso de muelle'])->assertSessionHasNoErrors();
        $event = AuditLog::query()->where('event', 'stock_rotation_overridden')->sole();
        $this->assertSame($old->id, $event->old_values['proposed'][0]['batch_id']);
        $this->assertSame($new->id, $event->new_values['selected'][0]['batch_id']);
        $this->assertSame('Acceso de muelle', $event->metadata['reason']);
        $this->assertSame($admin->id, $event->user_id);
        $this->assertDatabaseCount('inventory_movements', 0);

        $dispatch->update(['status' => GoodsDispatch::STATUS_SENT]);
        $workflow = app(GoodsDispatchWorkflowService::class);
        $this->assertTrue($workflow->applyMissingStock($dispatch));
        $this->assertFalse($workflow->applyMissingStock($dispatch));
        $movement = InventoryMovement::query()->sole();
        $this->assertSame(-100, (int) $movement->units_delta);
        $this->assertSame($event->id, $movement->metadata['stock_rotation']['exception_audit_id']);
        $this->assertSame(100, (int) $old->fresh()->quantity_units);
    }

    public function test_foreign_reservations_cannot_be_overridden_but_own_reservation_remains_eligible(): void
    {
        [$client, $item, $dispatch, $line] = $this->operation(StockRotationPolicy::Fifo);
        $old = $this->batch($item, 10);
        $new = $this->batch($item, 1);
        $client->forceFill(['stock_reservations_enabled_at' => now()])->save();
        $order = MerchandiseRequest::factory()->for($client)->create();
        $demand = $order->lines()->create([
            'item_id' => $item->id, 'units_per_pallet' => 100, 'requested_pallets' => 1, 'requested_units' => 100,
        ]);
        $admin = $this->actor(Role::ADMINISTRACION);
        app(StockReservations::class)->revise($order, $demand->id, $old->id, 100, 'hold-old', $admin);

        $this->actingAs($admin)->patch(route('dispatches.confirm-loading', $dispatch), [
            'stock_rotation_reason' => 'Se solicita forzar',
            'lines' => [['line_id' => $line->id, 'stock_pallet_id' => $old->id, 'loaded_quantity' => 1]],
        ])->assertSessionHasErrors('stock_rotation');
        $rotation = app(StockRotation::class);
        $this->assertSame([$new->id], $rotation->options($dispatch->fresh())[$line->id]->pluck('batch.id')->all());

        $dispatch->update(['merchandise_request_id' => $order->id]);
        $line->update(['source_request_line_id' => $demand->id]);
        $this->assertSame([$old->id, $new->id], $rotation->options($dispatch->fresh())[$line->id]->pluck('batch.id')->all());
        $this->assertSame(100, (int) $old->fresh()->quantity_units);
    }

    public function test_marked_peak_and_serials_are_confirmed_and_cannot_be_reused_in_another_load(): void
    {
        [$client, $item, $dispatch, $line] = $this->operation(StockRotationPolicy::Fefo);
        $batch = $this->batch($item, 2, 1, ['quantity_units' => 2, 'peak_1' => 2, 'serial_tracked' => true]);
        $actor = $this->actor(Role::ALMACEN);
        $receiptId = DB::table('goods_receipts')->insertGetId(['client_id' => $client->id, 'created_by' => $actor->id, 'status' => 'confirmed']);
        $receiptLineId = DB::table('goods_receipt_lines')->insertGetId(['goods_receipt_id' => $receiptId, 'item_id' => $item->id, 'quantity_units' => 2]);
        foreach (['01-A', '01-B'] as $serial) {
            DB::table('stock_serials')->insert([
                'item_id' => $item->id, 'stock_pallet_id' => $batch->id, 'goods_receipt_line_id' => $receiptLineId,
                'number' => $serial, 'number_key' => hash('sha256', $serial),
            ]);
        }
        $unit = app(LogisticUnits::class)->issue($batch, 1, ['01-A', '01-B'], (string) Str::uuid(), $actor);
        $payload = static fn (GoodsDispatchLine $dispatchLine): array => ['lines' => [[
            'line_id' => $dispatchLine->id,
            'allocations' => [[
                'stock_pallet_id' => $batch->id, 'loaded_pallets' => 0, 'selected_peak_indices' => [1],
                'serial_numbers' => "01-A\n01-B", 'logistic_unit_codes' => $unit->code,
            ]],
        ]]];

        $this->actingAs($actor)->patch(route('dispatches.confirm-loading', $dispatch), $payload($line))->assertSessionHasNoErrors();
        $this->assertNotNull($dispatch->fresh()->stock_rotation_confirmation);
        $this->assertDatabaseCount('inventory_movements', 0);

        $other = GoodsDispatch::factory()->for($client)->create();
        $otherLine = GoodsDispatchLine::factory()->for($other, 'dispatch')->for($item)->create(['units_per_pallet' => 100]);
        $this->patch(route('dispatches.confirm-loading', $other), $payload($otherLine))->assertSessionHasErrors('stock_rotation');
        $this->assertSame(['01-A', '01-B'], $batch->fresh()->serialNumbers());
    }

    public function test_disabled_policy_preserves_historical_loading_and_administration_can_configure_it(): void
    {
        [$client, $item, $dispatch, $line] = $this->operation();
        $this->batch($item, 10);
        $new = $this->batch($item, 1);
        $warehouse = $this->actor(Role::ALMACEN);
        $this->actingAs($warehouse)->patch(route('dispatches.confirm-loading', $dispatch), [
            'lines' => [['line_id' => $line->id, 'stock_pallet_id' => $new->id, 'loaded_quantity' => 1]],
        ])->assertSessionHasNoErrors();
        $this->assertNull($dispatch->fresh()->stock_rotation_confirmation);

        $input = ['name' => $client->name, 'code' => $client->code, 'active' => true, 'stock_rotation_policy' => 'fefo'];
        $this->put(route('clients.update', $client), $input)->assertForbidden();
        $this->actingAs($this->actor(Role::ADMINISTRACION))->put(route('clients.update', $client), $input)->assertSessionHasNoErrors();
        $this->assertSame(StockRotationPolicy::Fefo, $client->fresh()->stock_rotation_policy);
    }

    private function operation(?StockRotationPolicy $policy = null): array
    {
        $client = Client::factory()->create(['stock_rotation_policy' => $policy]);
        $item = Item::factory()->for($client)->create();
        $dispatch = GoodsDispatch::factory()->for($client)->create();
        $line = GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->for($item)->create([
            'units_per_pallet' => 100, 'requested_pallets' => 1, 'requested_units' => 100, 'pallets' => 1,
        ]);

        return [$client, $item, $dispatch, $line];
    }

    private function batch(Item $item, int $receivedDaysAgo, ?int $expiryDays = null, array $attributes = []): StockPallet
    {
        return StockPallet::factory()->for($item)->create([
            'lot' => 'ROT-'.Str::random(8), 'quantity_units' => 100, 'units_per_pallet' => 100, 'peak_1' => 0,
            'received_at' => today()->subDays($receivedDaysAgo),
            'shelf_life' => ['expiry' => $expiryDays === null ? 'unknown' : today()->addDays($expiryDays)->toDateString()],
            ...$attributes,
        ]);
    }

    private function actor(string $role): User
    {
        return User::factory()->for(Role::query()->where('slug', $role)->sole())->create();
    }
}
