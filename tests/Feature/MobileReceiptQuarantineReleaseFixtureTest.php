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
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\MobileReceiptQuarantineReleaseAuditException;
use Tests\Support\MobileReceiptQuarantineReleaseFixture;
use Tests\TestCase;

final class MobileReceiptQuarantineReleaseFixtureTest extends TestCase
{
    use RefreshDatabase;

    public function test_releases_the_ordinary_batch_and_keeps_both_controls_held(): void
    {
        Storage::fake('local');
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config([
            'mobile.variant' => 'grouped', 'mobile.receipt_quarantine_read' => true, 'mobile.receipt_quarantine_release' => true,
        ]);
        $admin = $this->actor('administracion', Role::ADMINISTRACION);
        $warehouse = $this->actor('almacen', Role::ALMACEN);
        $this->actor('almacen2', Role::ALMACEN);
        $fixture = new MobileReceiptQuarantineReleaseFixture('RL31DEC40B1');
        $manifest = $fixture->seed();
        $proof = $manifest['baseline'];
        $this->assertSame('held', $fixture->audit($proof, false)['quarantineReleaseState']);
        $adminHeaders = $this->headers($admin);
        $warehouseHeaders = $this->headers($warehouse);
        $newSession = $this->headers($admin);
        $root = '/api/mobile/v1/receipts/quarantines/';
        $path = $root.$manifest['caseId'];
        $scope = ['clientId' => $manifest['clientId'], 'warehouseId' => $manifest['warehouseId']];
        $query = '?'.http_build_query($scope);
        $otherPair = '?'.http_build_query(['clientId' => $manifest['otherClientId'], 'warehouseId' => $manifest['otherWarehouseId']]);

        $capabilities = $this->getJson('/api/mobile/v1/me', $adminHeaders)->assertOk()->json('capabilities');
        $access = collect($capabilities)->firstWhere('key', 'receipts.quarantine.release')['scopes'];
        $this->assertCount(1, $access);
        $this->assertSame($scope, array_intersect_key($access[0], $scope));
        $this->getJson('/api/mobile/v1/me', $warehouseHeaders)->assertOk()
            ->assertJsonMissing(['key' => 'receipts.quarantine.release'])->assertJsonFragment(['key' => 'receipts.quarantine.read']);
        $this->getJson($path.'/release-context'.$query, $warehouseHeaders)->assertForbidden();
        $this->getJson($root.$manifest['otherCaseId'].'/release-context'.$query, $adminHeaders)->assertNotFound();
        $this->getJson($root.$manifest['otherCaseId'].'/release-context'.$otherPair, $adminHeaders)->assertNotFound();
        $this->getJson($root.$manifest['protectedCaseId'].'/release-context'.$query, $adminHeaders)->assertConflict();
        $context = $this->getJson($path.'/release-context'.$query, $adminHeaders)->assertOk()
            ->assertJsonPath('caseId', $manifest['caseId'])->assertJsonPath('receiptId', $manifest['receiptId'])
            ->assertJsonPath('receiptReference', $manifest['reference'])->assertJsonPath('stockId', $manifest['stockId'])
            ->assertJsonPath('sku', $manifest['sku'])->assertJsonPath('lot', $manifest['lot'])
            ->assertJsonPath('location', $manifest['location'])->assertJsonPath('units', 6)->assertJsonPath('state', 'held')->json();
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $context['precondition']);

        $key = (string) Str::uuid();
        $body = ['precondition' => $context['precondition'], 'reason' => $manifest['reason']];
        $this->postJson($path.'/release'.$query, array_replace($body, ['precondition' => str_repeat('0', 64)]),
            $adminHeaders + ['Idempotency-Key' => $key])->assertConflict();
        $this->assertSame(0, $fixture->audit($proof, false)['quarantineReleaseReceipts']);

        $committed = $this->postJson($path.'/release'.$query, $body, $adminHeaders + ['Idempotency-Key' => $key])->assertOk()->json();
        $receiptPath = $path.'/release-operations/'.$key.$query;
        $this->getJson($receiptPath, $newSession)->assertOk()->assertExactJson($committed)
            ->assertJsonPath('operationKey', $key)->assertJsonPath('stockId', $manifest['stockId'])
            ->assertJsonPath('units', 6)->assertJsonPath('unitsDelta', 0)->assertJsonPath('movementType', 'unblock')
            ->assertJsonPath('state', 'released')->assertJsonMissingPath('reason');
        $this->getJson($receiptPath, $warehouseHeaders)->assertForbidden();
        $this->getJson($root.$manifest['otherCaseId'].'/release-operations/'.$key.$otherPair, $newSession)->assertNotFound();
        $this->postJson($path.'/release'.$query, $body, $newSession + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($committed);
        $this->postJson($path.'/release'.$query, array_replace($body, ['reason' => 'Otro motivo de prueba']),
            $newSession + ['Idempotency-Key' => $key])->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->getJson($path.'/release-context'.$query, $newSession)->assertConflict();
        $this->assertSame([
            'quarantineReleaseState' => 'released', 'quarantineReleaseUnits' => 6,
            'quarantineReleaseUnblocks' => 1, 'quarantineReleaseEvents' => 1,
            'quarantineReleaseReceipts' => 1, 'quarantineReleaseUnitsDelta' => 0, 'quarantineReleaseControlsHeld' => 2,
        ], $fixture->audit($proof, true));

        $control = DB::table('stock_pallets')->where('id', $manifest['otherStockId']);
        $control->update(['quantity_units' => 4]);
        try {
            $fixture->audit($proof, true);
            $this->fail('El auditor debe rechazar cambios de unidades sobre la retención de control.');
        } catch (MobileReceiptQuarantineReleaseAuditException $exception) {
            $this->assertContains('stock_pallets', $exception->failedChecks);
            $this->assertContains('control.partida_exacta', $exception->failedChecks);
        }
        $control->update(['quantity_units' => 3]);
        $this->assertSame(['quarantineReleaseScopesRetired' => 3, 'quarantineReleaseClientsArchived' => 2], $fixture->close());
        $this->getJson($receiptPath, $newSession)->assertForbidden();
        $this->assertDatabaseCount('inventory_movements', 4);
        $this->assertSame(11, (int) DB::table('inventory_movements')->sum('units_delta'));
        $this->assertDatabaseCount('stock_reservations', 0);
    }

    private function actor(string $name, string $role): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())
            ->create(['email' => $name.'@mobile-lab.test']);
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
