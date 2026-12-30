<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Booking;
use App\Models\Client;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\StockInventorySession;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use App\Services\Stock\BlindStockCount;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\MobileAgendaBlindFixture;
use Tests\Support\MobilePickingLabFixture;
use Tests\Support\MobilePutawayWindowFixture;
use Tests\TestCase;

final class MobileAgendaBlindFixtureTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1';

    private MobileAgendaBlindFixture $fixture;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        config(['mobile.blind_counts' => true]);
        $aurora = Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]);
        $brisa = Client::factory()->create(['code' => 'MOB-BRISA', 'active' => true]);
        Warehouse::factory()->for($aurora)->create(['code' => 'N90101', 'active' => true]);
        Warehouse::factory()->for($brisa)->create(['code' => 'N90102', 'active' => true]);
        foreach ([
            ['administracion', Role::ADMINISTRACION, null],
            ['almacen', Role::ALMACEN, null],
            ['almacen2', Role::ALMACEN, null],
            ['aurora', Role::CLIENTE, $aurora->id],
            ['brisa', Role::CLIENTE, $brisa->id],
            ['delegada', Role::CLIENTE, $aurora->id],
        ] as [$name, $slug, $clientId]) {
            User::factory()->withRole(Role::query()->where('slug', $slug)->sole())->create([
                'email' => $name.'@mobile-lab.test', 'client_id' => $clientId, 'active' => true,
                'portal_permissions' => $name === 'delegada' ? ['reports'] : null,
            ]);
        }
        $this->fixture = new MobileAgendaBlindFixture('RL30DEC32F1');
    }

    public function test_combined_fixture_exercises_real_authorization_and_retires_its_scopes(): void
    {
        $manifest = $this->fixture->seed();
        $this->assertNull($manifest['portalDraftReference']);
        $owner = $this->headers('aurora');
        $this->getJson(self::API.'/bookings?query='.$manifest['bookingReference'], $owner)
            ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $manifest['bookingId']);
        $this->getJson(self::API.'/bookings/'.$manifest['bookingOtherId'], $owner)->assertNotFound();
        $this->getJson(self::API.'/bookings', $this->headers('delegada'))->assertForbidden();

        $actor = $this->headers('almacen');
        $other = $this->headers('almacen2');
        $counts = self::API.'/inventory/blind-counts';
        $this->getJson($counts, $actor)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $manifest['blindCountId']);
        $this->getJson($counts.'/'.$manifest['blindCountId'], $actor)->assertOk()
            ->assertJsonPath('count.warehouseName', $manifest['blindCountWarehouse'])
            ->assertJsonPath('items.0.id', $manifest['blindCountLineId'])
            ->assertJsonPath('items.0.location', $manifest['blindCountLocation'])
            ->assertJsonPath('items.0.sku', $manifest['blindCountSku'])
            ->assertJsonPath('items.0.lot', $manifest['blindCountLot'])
            ->assertJsonPath('items.0.requiresSerials', false)
            ->assertJsonPath('items.0.round', 1)
            ->assertJsonMissingPath('items.0.expectedUnits')
            ->assertJsonMissingPath('items.0.expectedSerials');
        $this->getJson($counts.'/'.$manifest['blindCountId'], $other)->assertNotFound();
        $this->getJson($counts.'/'.$manifest['blindCountOtherId'], $actor)->assertNotFound();
        $this->getJson($counts.'/'.$manifest['blindCountOtherId'], $other)->assertOk();

        $this->assertSame([
            'cohort' => 'RL30DEC32F1', 'bookings' => 2, 'calendarSyncs' => 0, 'blindCounts' => 2,
            'countLines' => 2, 'countReadings' => 0, 'countDecisions' => 0, 'inventoryMovementsAfterSeed' => 0, 'units' => 17,
        ], $this->fixture->audit());
        $this->assertSame([
            'cohort' => 'RL30DEC32F1', 'scopesRetired' => 2, 'bookingsCancelled' => 2, 'recounterDisabled' => true,
        ], $this->fixture->close());
        $this->getJson($counts.'/'.$manifest['blindCountId'], $actor)->assertForbidden();
        $this->assertDatabaseHas('bookings', ['id' => $manifest['bookingId'], 'status' => Booking::STATUS_CANCELLED]);
        $this->assertDatabaseCount('stock_inventory_readings', 0);
    }

    public function test_audit_rejects_a_recorded_reading_and_scope_cleanup_remains_available(): void
    {
        $manifest = $this->fixture->seed();
        $count = StockInventorySession::query()->findOrFail($manifest['blindCountId']);
        $line = $count->countLines()->sole();
        app(BlindStockCount::class)->read($this->actor('almacen'), $count, $line, [
            'version' => 1, 'round' => 1, 'location' => $manifest['blindCountLocation'], 'item' => $manifest['blindCountSku'],
            'lot' => $manifest['blindCountLot'], 'physical' => 16,
        ]);

        try {
            $this->fixture->audit();
            $this->fail('Una lectura de recuento debe invalidar el ensayo de solo lectura.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Hubo una escritura de recuento', $exception->getMessage());
        } finally {
            $this->assertSame(2, $this->fixture->close()['scopesRetired']);
        }
        $this->assertDatabaseCount('stock_inventory_readings', 1);
    }

    public function test_the_optional_portal_reference_requires_the_exact_owner_and_completed_receipt(): void
    {
        $owner = $this->actor('aurora');
        $draft = MerchandiseRequest::factory()->create([
            'client_id' => $owner->client_id, 'requested_by' => $owner->id, 'status' => MerchandiseRequest::STATUS_DRAFT,
            'notes' => 'MOB-DRAFT-RL30DEC32A3-UI',
        ]);
        DB::table('mobile_portal_draft_receipts')->insert([
            'operation_key' => (string) Str::uuid(), 'actor_id' => $owner->id, 'client_id' => $owner->client_id,
            'merchandise_request_id' => $draft->id, 'fingerprint' => str_repeat('0', 64),
            'correlation_id' => (string) Str::uuid(), 'completed_at' => now(),
        ]);

        $this->assertSame($draft->referenceCode(), $this->fixture->seed()['portalDraftReference']);
        $this->assertSame(2, $this->fixture->close()['scopesRetired']);
    }

    public function test_optional_picking_callback_reads_one_plan_and_releases_the_synthetic_reservation_on_close(): void
    {
        config(['mobile.picking_planning' => true, 'wms.picking_laboratory' => true]);
        $picking = new MobilePickingLabFixture('RL30DEC32F2');
        $manifest = $picking->seed();
        $path = self::API.'/tasks/picking?clientId='.$manifest['pickingClientId'].'&warehouseId='.$manifest['pickingWarehouseId'];
        $this->getJson($path, $this->headers('almacen'))->assertOk()
            ->assertJsonPath('items.0.id', $manifest['pickingId'])->assertJsonPath('items.0.nextLocation', $manifest['pickingLocation'])
            ->assertJsonPath('workload.remainingUnits', $manifest['pickingUnits']);
        $this->getJson($path, $this->headers('almacen2'))->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($path, $this->headers('aurora'))->assertForbidden();
        $this->assertSame(0, $picking->audit()['pickingWrites']);
        $this->assertSame(['pickingScopesRetired' => 3, 'pickingPlanClosed' => true, 'pickingOrderCancelled' => true], $picking->close());
        $this->assertSame(0, StockReservation::query()->where('client_id', $manifest['pickingClientId'])->sum('remaining_units'));
    }

    public function test_capture_window_audits_each_receipt_once_without_changing_the_physical_balance(): void
    {
        config(['mobile.blind_capture' => true]);
        $manifest = $this->fixture->seed();
        foreach ([
            ['almacen2', 'blindCountOtherId', 'blindCountOtherLineId', 11],
            ['almacen', 'blindCountId', 'blindCountLineId', 11],
        ] as [$operator, $id, $line, $physical]) {
            $path = self::API.'/inventory/blind-counts/'.$manifest[$id].'/lines/'.$manifest[$line].'/readings';
            $headers = $this->headers($operator) + ['Idempotency-Key' => (string) Str::uuid()];
            $body = [
                'version' => 1, 'round' => 1, 'location' => $manifest['blindCountLocation'],
                'item' => $manifest['blindCountSku'], 'lot' => $manifest['blindCountLot'], 'physical' => $physical,
            ];
            $receipt = $this->postJson($path, $body, $headers)->assertOk()->json();
            $this->postJson($path, $body, $headers)->assertOk()->assertExactJson($receipt);
        }

        $audit = $this->fixture->audit(httpCapture: true, browserCapture: true);
        $this->assertSame(2, $audit['countReadings']);
        $this->assertSame(2, $audit['countReceipts']);
        $this->assertSame(0, $audit['countDecisions']);
        $this->assertSame(0, $audit['inventoryMovementsAfterSeed']);
        $this->assertSame(2, $this->fixture->close()['scopesRetired']);
    }

    public function test_putaway_window_uses_two_distinct_accredited_destinations_and_retires_test_scopes(): void
    {
        config(['mobile.putaway_confirm' => true, 'wms.putaway_laboratory' => true]);
        $fixture = new MobilePutawayWindowFixture('RL30DEC32F6');
        $manifest = $fixture->seed();
        foreach ([
            ['almacen2', 'putawayHttp'],
            ['almacen', 'putawayConsumer'],
        ] as [$actor, $sample]) {
            $work = $manifest[$sample];
            $path = self::API.'/tasks/putaway/'.$work['taskId'];
            $headers = $this->headers($actor);
            $state = $this->getJson($path, $headers)->assertOk()->json();
            $assignment = (string) Str::uuid();
            $receipt = $this->postJson($path.'/assignment', ['version' => $state['version']], $headers + ['Idempotency-Key' => $assignment])
                ->assertOk()->json();
            $intent = ['destinationId' => $work['destinationId'], 'unit' => $work['unit'], 'serials' => $work['serials']];
            foreach (['start' => [], 'issue' => $intent, 'confirm' => $intent + ['location' => $work['location']], 'close' => []] as $action => $fields) {
                if ($action === 'issue') {
                    $this->getJson($path, $headers)->assertOk()->assertJsonPath('destination.id', $work['destinationId']);
                }
                $receipt = $this->postJson($path.'/actions', [
                    'action' => $action, 'version' => $receipt['version'], 'assignmentId' => $assignment,
                ] + $fields, $headers + ['Idempotency-Key' => (string) Str::uuid()])->assertOk()->json();
            }
            $this->assertSame('closed', $receipt['taskStatus']);
        }
        $this->assertSame([
            'putawayCohort' => 'RL30DEC32F6', 'putawayStockUnits' => 4, 'putawayTransfers' => 2,
            'putawayDelta' => 0, 'putawayReceipts' => 2, 'putawayActiveHolds' => 0,
        ], $fixture->audit(browser: true));
        $this->assertSame(['putawayScopesRetired' => 2, 'putawayPilotClosed' => true], $fixture->close());
    }

    private function actor(string $name): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->sole();
    }

    private function headers(string $name): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $this->actor($name)->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
