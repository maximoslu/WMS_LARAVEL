<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\MobilePackingLabFixture;
use Tests\TestCase;

final class MobilePackingLabFixtureTest extends TestCase
{
    use RefreshDatabase;

    private MobilePackingLabFixture $fixture;

    private User $operator;

    private User $other;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        $this->client = Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]);
        $this->actor('aurora', Role::CLIENTE, $this->client);
        $this->actor('administracion', Role::ADMINISTRACION);
        $this->operator = $this->actor('almacen', Role::ALMACEN);
        $this->other = $this->actor('almacen2', Role::ALMACEN);
        $this->fixture = new MobilePackingLabFixture('RL30DEC32F5');
    }

    public function test_fixture_provides_exact_read_scopes_with_one_parcel_and_keeps_the_blind_count_scope(): void
    {
        $manifest = $this->fixture->seed();
        $blindWarehouse = Warehouse::factory()->for($this->client)->create(['code' => 'MOB-RL30DEC32F5-INV', 'active' => true]);
        $blindScope = OperationalTaskScope::query()->create([
            'client_id' => $this->client->id, 'warehouse_id' => $blindWarehouse->id,
            'user_id' => $this->operator->id, 'enabled' => true,
        ]);
        $path = '/api/mobile/v1/tasks/packing';
        $firstId = $manifest['packingId'];
        $otherId = $manifest['packingOtherId'];
        $this->authenticate($this->operator);
        config(['mobile.variant' => 'grouped', 'mobile.packing_read' => false]);
        $this->getJson($path)->assertNotFound();

        config(['mobile.packing_read' => true]);
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonFragment(['key' => 'packing.read']);
        $this->getJson($path)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $firstId)->assertJsonMissing(['id' => $otherId]);
        $this->getJson($path.'/'.$firstId)->assertOk()->assertJsonPath('status', 'pending')
            ->assertJsonPath('reference', $manifest['packingReference'])
            ->assertJsonPath('parcels', 1)->assertJsonPath('remainingUnits', 5);
        $this->getJson($path.'/'.$otherId)->assertNotFound();

        $this->authenticate($this->other);
        $this->getJson($path.'/'.$firstId)->assertNotFound();
        $this->getJson($path.'/'.$otherId)->assertOk()->assertJsonPath('reference', $manifest['packingOtherReference']);

        $this->assertSame(0, $this->fixture->audit($manifest['packingAuditSha256'])['packingWrites']);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('stock_reservations', 0);
        $this->assertDatabaseCount('goods_dispatches', 0);
        $this->assertDatabaseCount('packing_parcels', 1);
        $closed = $this->fixture->close($manifest['packingAuditSha256']);
        $this->assertSame(2, $closed['packingScopesRetired']);
        $this->assertSame(2, $closed['packingOrdersCancelled']);
        $this->assertDatabaseHas('operational_task_scopes', ['id' => $blindScope->id, 'enabled' => true]);
        $this->assertDatabaseHas('packing_profiles', ['warehouse_id' => $manifest['packingWarehouseId'], 'enabled' => false]);
        $this->assertDatabaseCount('packing_parcels', 1);
        $this->authenticate($this->operator);
        $this->getJson($path.'/'.$firstId)->assertNotFound();
    }

    public function test_fixture_audit_detects_a_changed_parcel_without_a_count_change(): void
    {
        $manifest = $this->fixture->seed();
        DB::table('packing_parcels')->where('packing_job_id', $manifest['packingId'])->update(['weight_g' => 51]);
        $this->assertDatabaseCount('packing_parcels', 1);

        try {
            $this->fixture->audit($manifest['packingAuditSha256']);
            $this->fail('La auditoría debía detectar la alteración del bulto.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Cambió la cohorte sintética de packing', $exception->getMessage());
        }

        $closed = $this->fixture->close($manifest['packingAuditSha256']);
        $this->assertSame(2, $closed['packingScopesRetired']);
        $this->assertSame(0, $closed['packingOrdersCancelled']);
        $this->assertDatabaseHas('packing_parcels', ['packing_job_id' => $manifest['packingId'], 'weight_g' => 51]);
    }

    public function test_fixture_audits_the_single_mobile_parcel_and_keeps_written_evidence_on_close(): void
    {
        $manifest = $this->fixture->seed();
        $path = '/api/mobile/v1/tasks/packing/'.$manifest['packingId'];
        $otherPath = '/api/mobile/v1/tasks/packing/'.$manifest['packingOtherId'];
        $this->authenticate($this->operator);
        $key = (string) Str::uuid();
        config(['mobile.variant' => 'grouped', 'mobile.packing_read' => true, 'mobile.packing_parcel' => true]);
        $context = $this->getJson($path.'/parcel-context')->assertOk()->assertJsonCount(1, 'lines')
            ->assertJsonPath('lines.0.sku', $manifest['packingSku'])->assertJsonPath('lines.0.remainingUnits', 5);
        $this->getJson($otherPath.'/parcel-context')->assertNotFound();
        $parcel = $this->postJson($path.'/parcels', [
            'lineId' => $context->json('lines.0.id'), 'quantityUnits' => $manifest['packingParcelUnits'],
            'packaging' => 'box', 'weightGrams' => 1200, 'lengthMm' => 300, 'widthMm' => 200, 'heightMm' => 150,
        ], ['Idempotency-Key' => $key])->assertOk()->json();

        $this->authenticate($this->other);
        $this->getJson($path.'/parcel-operations/'.$key)->assertNotFound();
        $this->authenticate($this->operator);
        $this->getJson($path.'/parcel-operations/'.$key)->assertOk()->assertExactJson($parcel);
        $this->getJson($path)->assertOk()->assertJsonPath('parcels', 2)->assertJsonPath('remainingUnits', 3);

        $this->assertSame([
            'packingJobs' => 2, 'packingParcels' => 2, 'packingRemainingUnits' => 3, 'packingWrites' => 1,
            'packingParcelReceipts' => 1, 'packingInventoryMovements' => 0, 'packingLabelCode' => $parcel['labelCode'],
        ], $this->fixture->auditParcel($manifest['packingAuditSha256']));

        DB::table('packing_parcels')->where('packing_job_id', $manifest['packingId'])->where('id', '!=', $parcel['parcelId'])
            ->update(['weight_g' => 51]);
        try {
            $this->fixture->auditParcel($manifest['packingAuditSha256']);
            $this->fail('La auditoría debía detectar la alteración del bulto original.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('fuera del único bulto Mobile esperado', $exception->getMessage());
        }

        $closed = $this->fixture->close($manifest['packingAuditSha256']);
        $this->assertSame(2, $closed['packingScopesRetired']);
        $this->assertSame(0, $closed['packingOrdersCancelled']);
        $this->assertDatabaseHas('packing_parcels', ['id' => $parcel['parcelId'], 'code' => $parcel['labelCode']]);
        $this->getJson($path.'/parcel-operations/'.$key)->assertForbidden();
    }

    public function test_fixture_audits_the_single_closure_of_prepacked_units_and_retires_access(): void
    {
        $fixture = new MobilePackingLabFixture('RL30DEC32F6', confirmation: true);
        $manifest = $fixture->seed();
        $this->assertSame(2, $manifest['packingParcels']);
        $this->assertSame(0, $manifest['packingRemainingUnits']);
        $this->assertSame(0, $fixture->audit($manifest['packingAuditSha256'])['packingWrites']);
        $path = '/api/mobile/v1/tasks/packing/'.$manifest['packingId'];
        $this->authenticate($this->operator);
        config(['mobile.variant' => 'grouped', 'mobile.packing_read' => true, 'mobile.packing_confirm' => true]);
        $context = $this->getJson($path.'/confirmation-context')->assertOk()->assertJsonPath('remainingUnits', 0)
            ->assertJsonPath('parcels', 2)->assertJsonPath('state', 'pending');
        $key = (string) Str::uuid();
        $receipt = $this->postJson($path.'/confirm', ['precondition' => $context->json('precondition')], ['Idempotency-Key' => $key])
            ->assertOk()->json();
        $this->authenticate($this->operator);
        $this->getJson($path.'/confirmation-operations/'.$key)->assertOk()->assertExactJson($receipt);
        $this->assertSame([
            'packingJobs' => 2, 'packingParcels' => 2, 'packingRemainingUnits' => 0, 'packingWrites' => 1,
            'packingConfirmationReceipts' => 1, 'packingInventoryMovements' => 0, 'packingDispatches' => 0, 'packingManifestUnits' => 0,
        ], $fixture->auditConfirmation($manifest['packingAuditSha256'], $manifest['packingJobUpdatedAt']));

        DB::table('packing_parcels')->where('packing_job_id', $manifest['packingId'])->update(['weight_g' => 51]);
        try {
            $fixture->auditConfirmation($manifest['packingAuditSha256'], $manifest['packingJobUpdatedAt']);
            $this->fail('La conciliación debía detectar una alteración de los bultos preparados.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('fuera de la única confirmación Mobile esperada', $exception->getMessage());
        }

        $closed = $fixture->close($manifest['packingAuditSha256']);
        $this->assertSame(2, $closed['packingScopesRetired']);
        $this->assertSame(0, $closed['packingOrdersCancelled']);
        $this->assertDatabaseHas('mobile_operation_receipts', ['operation_key' => $key]);
        $this->assertDatabaseHas('packing_jobs', ['id' => $manifest['packingId'], 'state' => 'packed']);
        $this->getJson($path.'/confirmation-operations/'.$key)->assertForbidden();
    }

    private function actor(string $name, string $role, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
            'active' => true, 'client_id' => $client?->id, 'email' => $name.'@mobile-lab.test',
        ]);
    }

    private function authenticate(User $actor): void
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => 'fixture-packing-'.$actor->id, 'platform' => 'web'],
        );
        $this->withToken($session['accessToken']);
    }
}
