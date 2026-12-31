<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\MobilePortalReturnLabFixture;
use Tests\TestCase;

final class MobilePortalReturnLabFixtureTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('selfServiceModes')]
    public function test_fixture_prepares_canonical_returns_and_audits_the_window(bool $pilot): void
    {
        $aurora = $this->prepareAccounts($pilot);
        $fixture = new MobilePortalReturnLabFixture('RL4700000002', $pilot);
        $manifest = $fixture->seed();
        $owner = $this->headers($manifest['ownerLogin']);
        $delegate = $this->headers($manifest['delegateLogin']);
        $control = $this->headers($manifest['controlLogin']);
        $other = $this->headers($manifest['otherLogin']);
        $route = '/api/mobile/v1/portal/returns';

        $this->getJson($route, $control)->assertForbidden();
        foreach ([$owner, $delegate] as $headers) {
            $firstPage = $this->getJson($route.'?limit=6', $headers);
            if ($pilot) {
                $firstPage->assertNotFound();
            } else {
                $firstPage->assertOk()->assertJsonPath('nextPage', 2)->assertJsonCount(6, 'items');
                $this->assertSame(array_slice($manifest['references'], 0, 6), array_column($firstPage->json('items'), 'reference'));
                $this->getJson($route.'?limit=6&page=2', $headers)->assertOk()
                    ->assertJsonCount(1, 'items')->assertJsonPath('items.0.reference', $manifest['references'][6]);
            }
        }
        $foreign = $this->getJson($route, $other);
        if ($pilot) {
            $foreign->assertNotFound();
        } else {
            $foreign->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.reference', $manifest['otherReference']);
        }

        $this->assertSame([
            'returns' => 8, 'lines' => 8, 'newStockWrites' => 0, 'newCaseWrites' => 0, 'newNotices' => 0,
            'sha256' => $manifest['sha256'],
        ], $fixture->audit($manifest['sha256']));
        DB::table('return_cases')->where('external_reference', $manifest['otherReference'])->update(['reason' => 'Cambio sintético']);
        try {
            $fixture->audit($manifest['sha256']);
            $this->fail('El auditor debe detectar una edición sin nuevas filas.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('modificó las devoluciones', $exception->getMessage());
        }
        $this->assertSame(['retiredClients' => 2, 'retiredAccounts' => 4, 'revokedSessions' => 4], $fixture->close());
        $this->assertTrue($aurora->fresh()->active);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertDatabaseCount('return_cases', 8);
        $this->getJson($route, $owner)->assertUnauthorized();
    }

    public function test_request_fixture_audits_exactly_one_unit_and_retires_access(): void
    {
        $aurora = $this->prepareAccounts(false);
        config(['mobile.variant' => 'grouped', 'mobile.portal_return_requests' => true]);
        $fixture = new MobilePortalReturnLabFixture('RL4700000003', false, request: true);
        $manifest = $fixture->seed();
        $hash = $manifest['sha256'];
        $this->assertSame(0, $fixture->audit($hash)['newCaseWrites']);
        $owner = $this->headers($manifest['ownerLogin']);
        $delegate = $this->headers($manifest['delegateLogin']);
        $other = $this->headers($manifest['otherLogin']);
        $shipment = '/api/mobile/v1/shipments/'.$manifest['shipmentId'];
        $options = $shipment.'/return-options';

        $this->getJson($shipment, $owner)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('shipment.reference', $manifest['shipmentReference'])->assertJsonPath('items.0.loadedUnits', 8);
        $line = $this->getJson($options, $owner)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.requestableUnits', $manifest['availableUnits'])->assertJsonPath('items.0.article', $manifest['article'])
            ->assertJsonPath('items.0.lot', $manifest['lot'])->json('items.0.id');
        $this->getJson($options, $delegate)->assertForbidden();
        $this->getJson($options, $other)->assertNotFound();
        $key = (string) Str::uuid();
        $receiptPath = '/api/mobile/v1/portal/return-requests/operations/'.$key;
        $receipt = $this->postJson($shipment.'/return-requests', [
            'lines' => [['id' => $line, 'quantity' => 1]], 'reason' => 'Alta sintética de una unidad',
        ], $owner + ['Idempotency-Key' => $key])->assertCreated()->json();
        $resume = $this->headers($manifest['ownerLogin']);
        $this->getJson($receiptPath, $resume)->assertOk()->assertExactJson($receipt);
        $this->getJson($receiptPath, $delegate)->assertForbidden();
        $this->getJson($receiptPath, $other)->assertNotFound();
        $this->assertSame([
            'returns' => 1, 'lines' => 1, 'newStockWrites' => 0, 'newCaseWrites' => 1, 'newNotices' => 0, 'sha256' => $hash,
        ], $fixture->audit($hash, submitted: true));
        DB::table('goods_dispatch_lines')->where('goods_dispatch_id', substr($manifest['shipmentId'], strlen('expedicion-')))
            ->update(['loaded_partial_units' => 9]);
        try {
            $fixture->audit($hash, submitted: true);
            $this->fail('El auditor debe rechazar cambios de una línea expedida.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('modificó las devoluciones', $exception->getMessage());
        }

        $this->assertSame(['retiredClients' => 2, 'retiredAccounts' => 4, 'revokedSessions' => 4], $fixture->close());
        $this->getJson($receiptPath, $resume)->assertUnauthorized();
        $this->assertTrue($aurora->fresh()->active);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertDatabaseCount('return_cases', 1);
    }

    public function test_race_fixture_provisions_two_titulars_and_rejects_non_lab_execution(): void
    {
        $aurora = $this->prepareAccounts(false);
        config(['mobile.variant' => 'grouped', 'mobile.portal_return_requests' => true]);
        $fixture = new MobilePortalReturnLabFixture('RL4700000004', false, request: true, race: true);
        $manifest = $fixture->seed();
        $hash = $manifest['sha256'];
        try {
            $fixture->auditRace($hash, '00000000-0000-4000-8000-000000000000');
            $this->fail('El ensayo debe rechazar una conexión sin el perímetro y marcador del Backend móvil.');
        } catch (RuntimeException $exception) {
            $this->assertSame('El ensayo exige el MySQL marcado del Backend móvil.', $exception->getMessage());
        }

        $owner = $this->headers($manifest['ownerLogin']);
        $contender = $this->headers($manifest['controlLogin']);
        $shipment = '/api/mobile/v1/shipments/'.$manifest['shipmentId'];
        $options = $shipment.'/return-options';
        $line = $this->getJson($options, $owner)->assertOk()
            ->assertJsonPath('items.0.requestableUnits', 8)->json('items.0.id');
        $this->getJson($options, $contender)->assertOk()->assertJsonPath('items.0.requestableUnits', 8);
        $post = fn (int $quantity, array $headers) => $this->postJson($shipment.'/return-requests', [
            'lines' => [['id' => $line, 'quantity' => $quantity]], 'reason' => 'Cohorte sintética para el cupo',
        ], $headers + ['Idempotency-Key' => (string) Str::uuid()]);
        $post(6, $owner)->assertCreated();
        $post(3, $contender)->assertUnprocessable();
        $this->getJson($options, $owner)->assertOk()->assertJsonPath('items.0.requestableUnits', 2);
        $this->assertSame([
            'returns' => 1, 'lines' => 1, 'newStockWrites' => 0, 'newCaseWrites' => 1, 'newNotices' => 0, 'sha256' => $hash,
        ], $fixture->audit($hash, submitted: true));
        $this->assertSame(['retiredClients' => 2, 'retiredAccounts' => 4, 'revokedSessions' => 2], $fixture->close());
        $this->assertTrue($aurora->fresh()->active);
        $this->assertDatabaseCount('inventory_movements', 1);
    }

    private function prepareAccounts(bool $pilot): Client
    {
        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        config(['wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => $pilot]);
        Queue::fake();
        $aurora = Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]);
        User::factory()->withRole(Role::query()->where('slug', Role::CLIENTE)->sole())->create([
            'client_id' => $aurora->id, 'email' => 'aurora@mobile-lab.test', 'active' => true, 'portal_permissions' => null,
        ]);
        User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->sole())
            ->create(['email' => 'administracion@mobile-lab.test', 'active' => true]);

        return $aurora;
    }

    public static function selfServiceModes(): array
    {
        return ['general' => [false], 'piloto' => [true]];
    }

    private function headers(string $login): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $login, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
