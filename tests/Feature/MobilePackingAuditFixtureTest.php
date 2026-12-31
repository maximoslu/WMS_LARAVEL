<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\MobilePackingAuditFixture;
use Tests\Support\MobilePackingAuditFixtureException;
use Tests\TestCase;

final class MobilePackingAuditFixtureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        foreach (['administracion' => Role::ADMINISTRACION, 'almacen' => Role::ALMACEN, 'almacen2' => Role::ALMACEN] as $name => $role) {
            User::factory()->withRole(Role::query()->where('slug', $role)->sole())
                ->create(['email' => $name.'@mobile-lab.test']);
        }
        config([
            'mobile.variant' => 'grouped', 'mobile.packing_read' => true, 'mobile.packing_audit_read' => true,
            'mobile.packing_parcel' => false, 'mobile.packing_parcel_mixed' => false, 'mobile.packing_confirm' => false,
            'wms.picking_laboratory' => true,
        ]);
    }

    public function test_the_canonical_events_are_visible_only_to_the_scoped_supervisor_and_keep_the_fixture_unchanged(): void
    {
        $fixture = new MobilePackingAuditFixture('RL31DEC37A1');
        $manifest = $fixture->seed();
        $headers = $this->headers('administracion');
        $operator = $this->headers('almacen');
        $control = $this->headers('almacen2');
        $base = '/api/mobile/v1/tasks/packing/';
        $primary = $base.$manifest['jobId'];
        $other = $base.$manifest['otherJobId'];
        $this->getJson('/api/mobile/v1/me', $headers)->assertOk()->assertJsonFragment(['key' => 'packing.audit.read']);
        $this->getJson('/api/mobile/v1/me', $operator)->assertOk()->assertJsonFragment(['key' => 'packing.read'])
            ->assertJsonMissing(['key' => 'packing.audit.read'])->assertJsonMissing(['key' => 'packing.confirm']);
        $history = $this->getJson($primary.'/audit', $headers)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('jobId', $manifest['jobId'])->assertJsonPath('clientId', $manifest['clientId'])
            ->assertJsonPath('warehouseId', $manifest['warehouseId'])->assertJsonPath('orderReference', $manifest['reference'])
            ->assertDontSee(MobilePackingAuditFixture::PRIVATE_REASON)->json();
        $this->assertSame($manifest['events'], array_column($history['items'], 'event'));
        $this->assertSame(['web', 'mobile', 'mobile', 'mobile'], array_column($history['items'], 'source'));
        $this->assertSame(['packing_reopened', 'packing_confirmed', 'parcel_registered', 'parcel_registered'], $manifest['events']);
        foreach ($history['items'] as $entry) {
            $this->assertSame(['id', 'event', 'source', 'occurredAt', 'reference'], array_keys($entry));
            $this->assertTrue(Str::isUuid($entry['reference']));
        }
        $this->getJson($primary.'/audit?limit=1', $headers)->assertOk()->assertJsonPath('nextPage', 2)
            ->assertJsonPath('items.0.id', $history['items'][0]['id']);
        $this->getJson($primary.'/audit?page=2&limit=1', $headers)->assertOk()->assertJsonPath('nextPage', 3)
            ->assertJsonPath('items.0.id', $history['items'][1]['id']);
        $this->getJson($primary.'/audit?event=parcel_registered', $headers)->assertOk()->assertJsonCount(2, 'items');
        $this->getJson($other.'/audit', $headers)->assertNotFound();
        $this->getJson($primary, $operator)->assertOk()->assertJsonPath('id', $manifest['jobId']);
        $this->getJson($primary.'/audit', $operator)->assertForbidden();
        $this->getJson($other, $control)->assertOk()->assertJsonPath('id', $manifest['otherJobId']);
        $this->getJson($other.'/audit', $control)->assertForbidden();
        $this->assertSame(['packingAuditJobs' => 2, 'packingAuditEvents' => 4, 'packingAuditControlEvents' => 4, 'packingAuditWrites' => 0],
            $fixture->audit($manifest['baseline']));

        $this->assertSame(['packingAuditScopesRetired' => 3, 'packingAuditClientsArchived' => 2], $fixture->close());
        $this->assertDatabaseCount('inventory_movements', 4);
        $this->assertDatabaseCount('stock_reservations', 4);
        $this->assertDatabaseCount('goods_dispatches', 0);
        $this->assertDatabaseCount('packing_jobs', 2);
        $this->assertDatabaseCount('mobile_operation_receipts', 2);
        $this->getJson($primary.'/audit', $headers)->assertForbidden();
    }

    public function test_snapshot_reports_only_the_changed_profile_and_receipt_using_their_real_keys(): void
    {
        $fixture = new MobilePackingAuditFixture('RL31DEC37A2');
        $manifest = $fixture->seed();
        $profile = DB::table('packing_profiles')->where('client_id', $manifest['clientId'])->where('warehouse_id', $manifest['warehouseId']);
        $proof = DB::table('mobile_operation_receipts')->where('client_id', $manifest['clientId'])->sole();
        $original = $profile->value('instructions');
        $profile->update(['instructions' => 'Cambio sintético en instrucciones']);
        DB::table('mobile_operation_receipts')->where('operation_key', $proof->operation_key)->update(['fingerprint' => str_repeat('0', 64)]);
        try {
            $fixture->audit($manifest['baseline']);
            $this->fail('El auditor debe rechazar cambios de datos durante la lectura.');
        } catch (MobilePackingAuditFixtureException $exception) {
            $this->assertSame(['principal.perfiles', 'principal.recibos_mobile'], $exception->failedChecks);
            $this->assertStringNotContainsString('Cambio sintético en instrucciones', $exception->getMessage());
            $this->assertStringNotContainsString($proof->operation_key, $exception->getMessage());
        }
        $profile->update(['instructions' => $original]);
        DB::table('mobile_operation_receipts')->where('operation_key', $proof->operation_key)->update(['fingerprint' => $proof->fingerprint]);
        $this->assertSame(0, $fixture->audit($manifest['baseline'])['packingAuditWrites']);
    }

    private function headers(string $name): array
    {
        $user = User::query()->where('email', $name.'@mobile-lab.test')->sole();
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $user->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
