<?php

namespace Tests\Feature;

use App\Models\InventoryMovement;
use App\Models\LocationCapacitySetting;
use App\Models\PdaSession;
use App\Models\PickingReplenishment;
use App\Models\ReceiptQuarantineCase;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Services\Pda\PdaIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PickingWaveFixture;
use Tests\TestCase;

final class PdaPickingReplenishmentTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('supplyLevels')]
    public function test_schedule_assigns_one_replenishment_and_pda_posts_one_verified_transfer(int $originUnits, int $quantity): void
    {
        $this->withoutVite();
        config(['wms.picking_laboratory' => true, 'wms.picking_replenishment_laboratory' => true]);
        ['admin' => $admin, 'operator' => $operator, 'scope' => $scope, 'first' => $origin, 'station' => $destination, 'stock' => $stock] = PickingWaveFixture::make();
        $stock[0]->update(['quantity_units' => $originUnits]);
        $this->actingAs($admin)->post(route('picking.replenishment.store'), $scope + [
            'item_id' => $stock[0]->item_id, 'reserve_location_id' => $origin->id, 'picking_location_id' => $destination->id,
            'minimum_units' => 4, 'maximum_units' => 20, 'automatic' => 1, 'operator_id' => $operator->id,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->artisan('wms:picking-replenishments:plan')->expectsOutput('1 reposiciones planificadas.')->assertSuccessful();
        $this->artisan('wms:picking-replenishments:plan')->expectsOutput('0 reposiciones planificadas.')->assertSuccessful();
        $job = PickingReplenishment::query()->sole();
        $this->assertSame($operator->id, $job->operator_id);
        $this->assertSame($quantity, $job->quantity_units);
        $this->assertSame(13 - $quantity, $job->assessment['uncovered_units']);
        $reserved = (int) StockReservation::query()->sum('remaining_units');

        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
        $device = $this->postJson(route('pda.devices.store'), $scope + ['label' => 'PDA reserva U11'])
            ->assertOk()->getCookie(PdaIdentity::DEVICE_COOKIE)->getValue();
        $this->postJson(route('pda.pins.store'), $scope + ['user_id' => $operator->id, 'pin' => '029513', 'pin_confirmation' => '029513'])->assertOk();
        $login = function () use ($operator, $device): void {
            $this->app['auth']->forgetGuards();
            $session = $this->withCookie(PdaIdentity::DEVICE_COOKIE, $device)
                ->postJson(route('pda.login'), ['email' => $operator->email, 'pin' => '029513'])
                ->assertOk()->getCookie(PdaIdentity::SESSION_COOKIE)->getValue();
            $this->withCookie(PdaIdentity::SESSION_COOKIE, $session);
        };

        $login();
        $this->get(route('pda.replenishments.index'))->assertOk()->assertSee($quantity.' uds.');
        $this->get(route('pda.replenishments.show', $job))->assertOk()->assertSee('Iniciar traslado');
        $route = route('pda.replenishments.execute', $job);
        $start = ['action' => 'start', 'operation_key' => (string) Str::uuid(), 'location' => $origin->code,
            'sku' => $stock[0]->item->sku, 'lot' => $stock[0]->lot];
        $this->postJson($route, ['lot' => 'otro-lote'] + $start)->assertUnprocessable();
        $capacity = LocationCapacitySetting::query()->create([
            'location_id' => $destination->id, 'version' => 1,
            'facts' => ['product_units' => ['status' => 'accredited', 'value' => $quantity - 1]],
        ]);
        $this->postJson($route, $start)->assertUnprocessable()->assertJsonValidationErrors('replenishment');
        $this->assertNull($job->fresh()->started_at);
        $capacity->update(['facts' => ['product_units' => ['status' => 'accredited', 'value' => $quantity]]]);
        $this->post($route, $start)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($route, $start)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('inventory_movements', 0);
        PdaSession::query()->update(['expires_at' => now()->subSecond()]);
        $this->getJson(route('pda.replenishments.show', $job))->assertUnauthorized();

        $login();
        $confirm = ['action' => 'confirm', 'operation_key' => (string) Str::uuid(), 'location' => $destination->code, 'quantity' => $quantity];
        $this->postJson($route, ['quantity' => $quantity + 1] + $confirm)->assertUnprocessable();
        $capacity->update(['facts' => ['product_units' => ['status' => 'accredited', 'value' => $quantity - 1]]]);
        $this->postJson($route, $confirm)->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->assertDatabaseCount('inventory_movements', 0);
        $capacity->update(['facts' => ['product_units' => ['status' => 'accredited', 'value' => $quantity]]]);
        $this->post($route, $confirm)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($route, $confirm)->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson($route, ['quantity' => $quantity + 1] + $confirm)->assertConflict();
        $movement = InventoryMovement::query()->sole();
        $this->assertSame($movement->id, $job->fresh()->inventory_movement_id);
        $this->assertSame($destination->id, $movement->to_location_id);
        $this->assertSame(0, $movement->units_delta);
        $this->assertSame($originUnits - $quantity, $stock[0]->fresh()->quantity_units);
        $this->assertSame($quantity, (int) StockPallet::query()->where('location_id', $destination->id)->sum('quantity_units'));
        $this->assertSame($reserved, (int) StockReservation::query()->sum('remaining_units'));
    }

    public static function supplyLevels(): array
    {
        return ['completa' => [30, 13], 'parcial por stock libre' => [16, 3]];
    }

    public function test_the_destination_maximum_counts_quarantined_stock_without_creating_a_task(): void
    {
        $this->withoutVite();
        config(['wms.picking_laboratory' => true, 'wms.picking_replenishment_laboratory' => true]);
        ['admin' => $admin, 'operator' => $operator, 'scope' => $scope, 'first' => $origin, 'station' => $destination, 'stock' => $stock] = PickingWaveFixture::make();
        StockPallet::factory()->for($stock[0]->item)->for($destination)->create([
            'lot' => 'CUARENTENA-REP', 'quantity_units' => 20, 'units_per_pallet' => 0, 'full_pallets' => 0,
            'peaks_count' => 0, 'peak_1' => 0, 'blocked_reason' => ReceiptQuarantineCase::BATCH_MARKER.'laboratorio',
            'active' => true, 'status' => StockPallet::STATUS_BLOCKED,
        ]);
        $this->actingAs($admin)->post(route('picking.replenishment.store'), $scope + [
            'item_id' => $stock[0]->item_id, 'reserve_location_id' => $origin->id, 'picking_location_id' => $destination->id,
            'minimum_units' => 4, 'maximum_units' => 20, 'automatic' => 1, 'operator_id' => $operator->id,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->artisan('wms:picking-replenishments:plan')->expectsOutput('0 reposiciones planificadas.')->assertSuccessful();
        $this->assertDatabaseCount('picking_replenishments', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }
}
