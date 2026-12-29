<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Stock\GuidedPicking;
use App\Services\Stock\StockReservations;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PreparationProposalsTest extends TestCase
{
    use RefreshDatabase;

    public function test_preparation_scope_requires_one_attested_warehouse_for_every_current_reservation(): void
    {
        $this->withoutVite()->seed(RoleSeeder::class);
        $admin = $this->staff(Role::ADMINISTRACION);
        $atlas = Client::factory()->create(['stock_reservations_enabled_at' => now(), 'name' => 'Atlas preparación']);
        $litoral = Client::factory()->create(['stock_reservations_enabled_at' => now(), 'name' => 'Litoral preparación']);
        $shared = Warehouse::factory()->create(['client_id' => null, 'code' => 'PREP-COMPARTIDA']);
        $elsewhere = Warehouse::factory()->for($atlas)->create(['code' => 'PREP-ATLAS-SUR']);
        $foreign = Warehouse::factory()->for($litoral)->create(['code' => 'PREP-LITORAL']);
        $location = Location::factory()->for($shared)->create(['code' => 'PREP-A1']);
        $alternate = Location::factory()->for($elsewhere)->create(['code' => 'PREP-A2']);
        $foreignLocation = Location::factory()->for($foreign)->create(['code' => 'PREP-L1']);
        OperationalTaskScope::query()->create(['user_id' => $admin->id, 'client_id' => $atlas->id, 'warehouse_id' => $shared->id, 'enabled' => true]);
        $item = Item::factory()->for($atlas)->create(['stock_category' => Item::CATEGORY_MISC]);
        $batch = $this->batch($item, $location, ['stock_category' => StockPallet::CATEGORY_MISC]);
        $otherBatch = $this->batch($item, $alternate);
        $foreignBatch = $this->batch($item, $foreignLocation);
        $litoralBatch = $this->batch(Item::factory()->for($litoral)->create(), $location);

        $visible = $this->order($atlas);
        $this->reserve($visible, $batch, $admin, 3);
        $this->reserve($visible, $batch, $admin, 4);
        $outside = $this->order($atlas);
        $this->reserve($outside, $otherBatch, $admin);
        $otherClient = $this->order($litoral);
        $this->reserve($otherClient, $litoralBatch, $admin);
        $crossed = $this->order($atlas);
        $this->reserve($crossed, $foreignBatch, $admin);
        $several = $this->order($atlas);
        $this->reserve($several, $batch, $admin);
        $this->reserve($several, $otherBatch, $admin);
        $inconsistent = $this->order($atlas);
        $hold = $this->reserve($inconsistent, $batch, $admin);
        DB::table('stock_reservations')->insert([
            'client_id' => $litoral->id, 'merchandise_request_id' => $inconsistent->id,
            'merchandise_request_line_id' => $hold->merchandise_request_line_id, 'stock_pallet_id' => $batch->id, 'remaining_units' => 1,
        ]);
        $expired = $this->order($atlas);
        $this->reserve($expired, $batch, $admin)->update(['expires_at' => now()->subMinute()]);
        $released = $this->order($atlas);
        $release = $this->reserve($released, $batch, $admin);
        app(StockReservations::class)->revise($released, $release->merchandise_request_line_id, $batch->id, 0,
            (string) Str::uuid(), $admin, $release->id, reason: 'Liberación de prueba');
        $overallocated = $this->order($atlas);
        $overallocatedBatch = $this->batch($item, $location, ['quantity_units' => 5]);
        $firstHold = $this->reserve($overallocated, $overallocatedBatch, $admin, 3);
        $secondHold = $this->reserve($overallocated, $overallocatedBatch, $admin, 2);
        $secondHold->update(['remaining_units' => 3]);
        $this->assertSame(3, $firstHold->remaining_units);
        $this->task($visible, $elsewhere, $admin, OperationalTask::PENDING);
        $closed = $this->task($visible, $shared, $admin, OperationalTask::CLOSED);

        $url = route('shift-board.proposals', ['type' => 'preparacion']);
        $this->actingAs($admin)->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertViewHas('proposals', fn (Paginator $page) => $page->getCollection()->pluck('source_id')->map(intval(...))->all() === [$visible->id])
            ->assertSee('Preparación pendiente')->assertSee('7 unidades reservadas en esta nave')->assertSee(route('merchandise-requests.show', $visible))
            ->assertDontSee('Litoral preparación');
        $this->get(route('merchandise-requests.show', $visible))->assertOk();
        $this->get(route('shift-board.proposals', ['type' => 'preparacion', 'warehouse_id' => $elsewhere->id]))
            ->assertOk()->assertSee('No hay propuestas pendientes');
        $closed->update(['status' => OperationalTask::PAUSED]);
        $this->task($visible, $shared, $admin, OperationalTask::INCIDENT);
        $this->get($url)->assertOk()->assertSee('No hay propuestas pendientes');
        $this->actingAs($this->staff(Role::SUPERADMIN))->get($url)->assertOk()
            ->assertViewHas('proposals', fn (Paginator $page) => $page->getCollection()->pluck('source_id')->map(intval(...))->sort()->values()->all()
                === [$outside->id, $otherClient->id]);
        $this->actingAs($this->staff(Role::ALMACEN))->get($url)->assertForbidden();
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('operational_tasks', 3);
        $this->assertSame(7, (int) StockReservation::query()->where('merchandise_request_id', $visible->id)->sum('remaining_units'));
    }

    public function test_ordinary_remainder_requires_a_current_reserve_on_a_line_without_an_applied_dispatch(): void
    {
        $this->withoutVite()->seed(RoleSeeder::class);
        $admin = $this->staff(Role::SUPERADMIN);
        $client = Client::factory()->create(['stock_reservations_enabled_at' => now()]);
        $warehouse = Warehouse::factory()->for($client)->create(['code' => 'PREP-PARCIAL']);
        $location = Location::factory()->for($warehouse)->create(['code' => 'PREP-P1']);
        $item = Item::factory()->for($client)->create();
        $batch = $this->batch($item, $location);
        $partial = $this->order($client, MerchandiseRequest::STATUS_PARTIALLY_FULFILLED);
        $later = $this->reserve($partial, $batch, $admin, 6);
        $served = $this->line($partial, $item);
        $dispatch = GoodsDispatch::factory()->for($client)->create([
            'merchandise_request_id' => $partial->id, 'status' => GoodsDispatch::STATUS_SENT, 'stock_applied_at' => now(),
        ]);
        $dispatchLine = GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->for($item)->create([
            'source_request_line_id' => $served->id, 'line_type' => 'unit', 'loaded_partial_units' => 10,
        ]);
        $draft = $this->order($client);
        $this->reserve($draft, $batch, $admin);
        $draft->update(['status' => MerchandiseRequest::STATUS_DRAFT]);

        $url = route('shift-board.proposals', ['type' => 'preparacion']);
        $this->actingAs($admin)->get($url)->assertOk()
            ->assertViewHas('proposals', fn (Paginator $page) => $page->getCollection()->pluck('source_id')->map(intval(...))->all() === [$partial->id])
            ->assertSee('6 unidades reservadas en esta nave');
        $dispatchLine->update(['source_request_line_id' => $later->merchandise_request_line_id]);
        $this->get($url)->assertOk()->assertSee('No hay propuestas pendientes');
        $dispatchLine->update(['source_request_line_id' => $served->id]);
        $partial->update(['remainder_closed_at' => now()]);
        $this->get($url)->assertOk()->assertSee('No hay propuestas pendientes');
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('operational_tasks', 0);
    }

    private function batch(Item $item, Location $location, array $attributes = []): StockPallet
    {
        return StockPallet::factory()->for($item)->for($location)->create($attributes + [
            'lot' => null, 'quantity_units' => 100, 'units_per_pallet' => 0, 'full_pallets' => 0, 'peak_1' => 0,
        ]);
    }

    private function order(Client $client, string $status = MerchandiseRequest::STATUS_PENDING): MerchandiseRequest
    {
        return MerchandiseRequest::factory()->for($client)->create(['status' => $status]);
    }

    private function line(MerchandiseRequest $order, Item $item): MerchandiseRequestLine
    {
        return $order->lines()->create([
            'item_id' => $item->id, 'line_type' => 'unit', 'requested_units' => 10,
            'requested_pallets' => 0, 'requested_peaks' => 0, 'units_per_pallet' => 0,
        ]);
    }

    private function reserve(MerchandiseRequest $order, StockPallet $batch, User $actor, int $units = 2): StockReservation
    {
        $line = $this->line($order, $batch->item);

        return app(StockReservations::class)->revise($order, $line->id, $batch->id, $units, (string) Str::uuid(), $actor);
    }

    private function task(MerchandiseRequest $order, Warehouse $warehouse, User $actor, string $status): OperationalTask
    {
        return OperationalTask::query()->create([
            'client_id' => $order->client_id, 'warehouse_id' => $warehouse->id, 'created_by' => $actor->id,
            'kind' => 'preparacion', 'source_type' => GuidedPicking::SOURCE, 'source_id' => $order->id,
            'occurrence' => (string) Str::uuid(), 'creation_key' => (string) Str::uuid(), 'priority' => 3, 'status' => $status, 'version' => 1,
        ]);
    }

    private function staff(string $role): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create();
    }
}
