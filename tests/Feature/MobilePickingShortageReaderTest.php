<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\GuidedPickingRun;
use App\Models\InventoryMovement;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockInventorySchedule;
use App\Models\StockInventorySession;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use App\Services\Stock\BlindStockCount;
use App\Services\Stock\PickingShortageCounts;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\MobilePickingLabFixture;
use Tests\Support\MobilePickingShortageReviewFixture;
use Tests\TestCase;

final class MobilePickingShortageReaderTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1/tasks/picking/shortages/';

    protected function setUp(): void
    {
        parent::setUp();
        config(['mobile.picking_shortage_read' => true, 'wms.picking_laboratory' => true]);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        foreach ([
            'administracion' => Role::ADMINISTRACION, 'direccion' => Role::SUPERADMIN,
            'almacen' => Role::ALMACEN, 'almacen2' => Role::ALMACEN,
        ] as $name => $role) {
            User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
                'email' => $name.'@mobile-lab.test', 'active' => true,
            ]);
        }
    }

    public function test_reader_tracks_canonical_count_and_explicit_reconciliation_without_disclosing_readings(): void
    {
        [$fixture, $run, $reference] = $this->report('RL30DEC32F7');
        $url = $this->url($reference, $fixture);
        $admin = $this->actor('administracion');
        $headers = $this->headers($admin);
        $actor = $this->actor('almacen');
        $reserve = $run->lines()->sole()->reservation;
        $stock = $reserve->batch()->firstOrFail()->getRawOriginal();
        $movementCount = InventoryMovement::query()->count();

        $reported = $this->getJson($url, $headers)->assertOk()
            ->assertJsonPath('reference', $reference)->assertJsonPath('runId', $fixture['pickingId'])
            ->assertJsonPath('clientId', $fixture['pickingClientId'])->assertJsonPath('warehouseId', $fixture['pickingWarehouseId'])
            ->assertJsonPath('orderReference', $fixture['pickingOrderReference'])->assertJsonPath('sku', $fixture['pickingSku'])
            ->assertJsonPath('location', $fixture['pickingLocation'])->assertJsonPath('pickedUnits', 6)->assertJsonPath('missingUnits', 3)
            ->assertJsonPath('reconciliation', ['state' => 'reported', 'reconciledAt' => null])->json();
        $this->assertSame([
            'reference', 'runId', 'clientId', 'warehouseId', 'orderReference', 'sku', 'location',
            'pickedUnits', 'missingUnits', 'reportedAt', 'reconciliation',
        ], array_keys($reported));

        StockInventorySchedule::query()->create([
            'created_by' => $admin->id, 'scope' => [
                'client_id' => (int) $fixture['pickingClientId'], 'warehouse_id' => (int) $fixture['pickingWarehouseId'],
                'zone' => 'PICK-A', 'counter_id' => $actor->id, 'recounter_id' => $this->actor('almacen2')->id,
            ], 'interval_days' => 7, 'next_date' => today(), 'active' => true,
        ]);
        $review = app(PickingShortageCounts::class);
        $this->assertSame(1, $review->generate());
        $session = StockInventorySession::query()->sole();
        $this->getJson($url, $headers)->assertOk()->assertExactJson(array_replace($reported, [
            'reconciliation' => ['state' => 'counting', 'reconciledAt' => null],
        ]));

        app(BlindStockCount::class)->read($actor, $session, $session->countLines()->sole(), [
            'round' => 1, 'version' => 1, 'physical' => 9, 'location' => $fixture['pickingLocation'],
            'item' => $fixture['pickingSku'], 'lot' => $fixture['pickingLot'],
        ]);
        $this->getJson($url, $headers)->assertOk()->assertExactJson(array_replace($reported, [
            'reconciliation' => ['state' => 'count_closed', 'reconciledAt' => null],
        ]));

        $review->reconcile($admin, $session, 'Cotejado en el recuento vigente');
        $reconciled = $this->getJson($url, $headers)->assertOk()->assertJsonPath('reconciliation.state', 'reconciled')->json();
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $reconciled['reconciliation']['reconciledAt']);
        $this->assertSame($reported['reportedAt'], $reconciled['reportedAt']);
        $this->assertSame(9, $reserve->fresh()->remaining_units);
        $this->assertSame($stock, $reserve->batch()->firstOrFail()->getRawOriginal());
        $this->assertDatabaseCount('inventory_movements', $movementCount);
        $this->assertDatabaseCount('packing_jobs', 0);
        $this->assertDatabaseCount('goods_dispatches', 0);
    }

    public function test_reference_lookup_is_exact_and_keeps_canonical_role_and_live_scope(): void
    {
        [$fixture, , $reference] = $this->report('RL30DEC32F7');
        [$outside, , $outsideReference] = $this->report('RL30DEC32F8');
        $admin = $this->actor('administracion');
        $headers = $this->headers($admin);
        $executive = $this->headers($this->actor('direccion'));
        $warehouse = $this->headers($this->actor('almacen'));
        $url = $this->url($reference, $fixture);

        $this->getJson($url, $headers)->assertOk();
        $this->getJson($url, $executive)->assertOk();
        $this->getJson($url, $warehouse)->assertForbidden();
        $this->getJson('/api/mobile/v1/me', $warehouse)->assertOk()->assertJsonMissing(['key' => 'picking.shortages.read']);
        $this->getJson('/api/mobile/v1/me', $headers)->assertOk()->assertJsonFragment(['key' => 'picking.shortages.read'])
            ->assertJsonFragment(['clientId' => $fixture['pickingClientId'], 'warehouseId' => $fixture['pickingWarehouseId']]);
        $this->getJson($this->url($reference, $outside), $headers)->assertNotFound();
        $this->getJson($this->url($outsideReference, array_replace($outside, ['pickingWarehouseId' => $fixture['pickingWarehouseId']])), $headers)
            ->assertNotFound();
        $this->getJson(self::API.$reference, $headers)->assertUnprocessable();
        $this->getJson($this->url('PICK-SHORT-999999', $fixture), $headers)->assertNotFound();
        $this->getJson($this->url('PICK-SHORT-0001', $fixture), $headers)->assertNotFound();
        OperationalTaskScope::query()->where('user_id', $admin->id)->where('client_id', $fixture['pickingClientId'])
            ->where('warehouse_id', $fixture['pickingWarehouseId'])->update(['enabled' => false]);
        $this->getJson($url, $headers)->assertNotFound();
        $this->getJson($this->url($outsideReference, $outside), $headers)->assertOk();
        $this->getJson($url, $executive)->assertOk();
        DB::table('warehouses')->where('id', $fixture['pickingWarehouseId'])->update(['active' => false]);
        $this->getJson($url, $executive)->assertNotFound();

        config(['mobile.picking_shortage_read' => false]);
        $this->getJson($this->url($outsideReference, $outside), $headers)->assertNotFound();
        $this->getJson('/api/mobile/v1/me', $headers)->assertOk()->assertJsonMissing(['key' => 'picking.shortages.read']);
    }

    public function test_cursor_with_a_different_location_or_without_reconciliation_marker_proves_no_state_change(): void
    {
        [$fixture, $run, $reference] = $this->report('RL30DEC32F7');
        $actor = $this->actor('administracion');
        $headers = $this->headers($actor);
        $url = $this->url($reference, $fixture);
        $line = $run->lines()->sole();
        $session = StockInventorySession::query()->create([
            'mode' => StockInventorySession::MODE_BLIND, 'status' => StockInventorySession::STATUS_COMPLETED,
            'uuid' => (string) Str::uuid(), 'client_id' => $fixture['pickingClientId'], 'started_by' => $actor->id,
            'started_at' => now(), 'completed_at' => now(),
            'scope_filters' => [
                'shortage_reference' => $reference, 'warehouse_id' => $run->task->warehouse_id,
                'shortage_location_id' => $line->plan['location_id'] + 10, 'shortage_item_id' => $line->plan['item_id'],
                'shortage_stock_pallet_id' => $line->stock_pallet_id,
            ],
        ]);
        DB::table('inventory_shortage_cursors')->insert([
            'reference' => $reference, 'result' => 'created', 'stock_inventory_session_id' => $session->id,
        ]);
        $this->getJson($url, $headers)->assertOk()->assertJsonPath('reconciliation', ['state' => 'reported', 'reconciledAt' => null]);
        DB::table('inventory_shortage_cursors')->where('reference', $reference)->update(['result' => 'reconciled']);
        $this->getJson($url, $headers)->assertOk()->assertJsonPath('reconciliation', ['state' => 'reported', 'reconciledAt' => null]);
    }

    public function test_review_window_prepares_one_canonical_count_and_protects_its_two_cases_during_reads(): void
    {
        [$outside, , $outsideReference] = $this->report('RL30DEC32F8');
        $admin = $this->actor('administracion');
        StockInventorySchedule::query()->create([
            'created_by' => $admin->id, 'scope' => [
                'client_id' => (int) $outside['pickingClientId'], 'warehouse_id' => (int) $outside['pickingWarehouseId'],
                'zone' => 'PICK-A', 'counter_id' => $this->actor('almacen')->id, 'recounter_id' => $this->actor('almacen2')->id,
            ], 'interval_days' => 7, 'next_date' => today(), 'active' => true,
        ]);
        $scenario = new MobilePickingShortageReviewFixture('RL30DEC32F7');
        $fixture = $scenario->seed();
        $this->assertDatabaseCount('stock_inventory_sessions', 1);
        $this->assertDatabaseMissing('inventory_shortage_cursors', ['reference' => $outsideReference]);
        $this->assertDatabaseHas('inventory_shortage_cursors', ['reference' => $fixture['reviewReference'], 'result' => 'reconciled']);
        $this->assertDatabaseMissing('inventory_shortage_cursors', ['reference' => $fixture['reviewOtherReference']]);

        $pair = ['pickingClientId' => $fixture['reviewClientId'], 'pickingWarehouseId' => $fixture['reviewWarehouseId']];
        $this->getJson($this->url($fixture['reviewReference'], $pair), $this->headers($admin))
            ->assertOk()->assertJsonPath('reconciliation.state', 'reconciled');
        $this->assertSame([
            'pickingShortageReviewCases' => 2, 'pickingShortageReviewReconciled' => 1, 'pickingShortageReviewWrites' => 0,
        ], $scenario->audit($fixture['reviewAuditSha256']));
        $this->assertSame(['pickingShortageReviewScopesRetired' => 6, 'pickingShortageReviewArchived' => true], $scenario->close());
        $this->assertDatabaseHas('clients', ['id' => $fixture['reviewClientId'], 'active' => false]);
        $this->assertSame(StockInventorySession::STATUS_COMPLETED, StockInventorySession::query()->sole()->status);
    }

    private function report(string $cohort): array
    {
        $scenario = new MobilePickingLabFixture($cohort, shortage: true);
        $fixture = $scenario->seed();
        $run = GuidedPickingRun::query()->findOrFail($fixture['pickingId']);

        return [$fixture, $run, $scenario->reportShortage()->reference];
    }

    private function url(string $reference, array $fixture): string
    {
        return self::API.$reference.'?'.http_build_query([
            'clientId' => $fixture['pickingClientId'], 'warehouseId' => $fixture['pickingWarehouseId'],
        ]);
    }

    private function actor(string $name): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->sole();
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
