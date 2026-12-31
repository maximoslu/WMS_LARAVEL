<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\ReturnLine;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\MobileReturnEvidenceFixture;
use Tests\Support\MobileReturnRejectionFixture;
use Tests\TestCase;

final class MobileReturnRejectionFixtureTest extends TestCase
{
    use RefreshDatabase;

    public function test_rejection_preserves_the_original_evidence_and_live_hold_and_returns_one_proof(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Http::preventStrayRequests();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config([
            'mobile.variant' => 'grouped', 'mobile.return_rejection' => true, 'mobile.return_reintegration' => false,
            'wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => false,
        ]);
        $admin = $this->actor('administracion', Role::ADMINISTRACION);
        $worker = $this->actor('almacen', Role::ALMACEN);
        $this->actor('almacen2', Role::ALMACEN);
        $this->actor('aurora', Role::CLIENTE, Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]));

        $fixture = new MobileReturnRejectionFixture('RL31DEC54B1234');
        $manifest = $fixture->seed();
        $this->assertSame(30, strlen($manifest['dispatchReference']));
        $proof = $manifest['baseline'];
        $this->assertSame('inspected', $fixture->audit($proof, false)['returnRejectionLineState']);
        $adminHeaders = $this->headers($admin);
        $workerHeaders = $this->headers($worker);
        $ownHeaders = $this->headers(User::query()->where('email', $manifest['ownerLogin'])->sole());
        $otherHeaders = $this->headers(User::query()->where('email', $manifest['otherOwnerLogin'])->sole());
        $return = '/api/mobile/v1/returns';
        $portal = '/api/mobile/v1/portal/returns/';
        $path = $return.'/'.$manifest['returnId'].'/lines/'.$manifest['lineId'];
        $outside = $return.'/'.$manifest['otherReturnId'].'/lines/'.$manifest['otherLineId'];
        $held = $return.'/'.$manifest['heldReturnId'].'/lines/'.$manifest['heldLineId'];
        $queue = $return.'/rejection-queue?'.http_build_query(['clientId' => $manifest['clientId'], 'warehouseId' => $manifest['warehouseId']]);
        $outsideQueue = $return.'/rejection-queue?'.http_build_query([
            'clientId' => $manifest['otherClientId'], 'warehouseId' => $manifest['otherWarehouseId'],
        ]);
        $this->getJson('/api/mobile/v1/me', $adminHeaders)->assertOk()->assertJsonFragment(['key' => 'returns.reject']);
        $this->getJson($queue, $workerHeaders)->assertForbidden();
        $this->getJson($outsideQueue, $adminHeaders)->assertNotFound();
        $item = $this->getJson($queue, $adminHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseId', $manifest['returnId'])->assertJsonPath('items.0.lineId', $manifest['lineId'])
            ->assertJsonPath('items.0.classification', 'damaged')->assertJsonPath('items.0.expectedUnits', 3)
            ->assertJsonPath('items.0.receivedUnits', 2)->json('items.0');
        $this->getJson($portal.$manifest['heldReturnId'], $ownHeaders)->assertOk()->assertJsonPath('lines.0.stateLabel', 'En cuarentena');
        $line = ReturnLine::query()->findOrFail($manifest['lineId']);
        $before = $line->evidence_path;
        $key = (string) Str::uuid();
        $intent = ['precondition' => $item['precondition'], 'reason' => $manifest['reason']];
        $receiptPath = '/rejection-operations/'.$key;
        $this->getJson($path.$receiptPath, $adminHeaders)->assertNotFound();
        $this->postJson($held.'/reject', $intent, $adminHeaders + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $receipt = $this->postJson($path.'/reject', $intent, $adminHeaders + ['Idempotency-Key' => $key])->assertOk()->json();
        $this->deleteJson('/api/mobile/v1/auth/sessions/current', [], $adminHeaders)->assertNoContent();
        $recovered = $this->headers($admin);
        $this->getJson($path.$receiptPath, $recovered)->assertOk()->assertExactJson($receipt)->assertJsonPath('operationKey', $key)
            ->assertJsonPath('correlationId', $key)->assertJsonPath('caseId', $manifest['returnId'])->assertJsonPath('lineId', $manifest['lineId'])
            ->assertJsonPath('state', 'rejected')->assertJsonPath('classification', 'damaged')
            ->assertJsonPath('expectedUnits', 3)->assertJsonPath('receivedUnits', 2)
            ->assertJsonMissingPath('movementId')->assertJsonMissingPath('receiptId')
            ->assertJsonMissingPath('evidencePath')->assertJsonMissingPath('evidenceHash')->assertJsonMissingPath('evidenceMime');
        $this->getJson($path.$receiptPath, $workerHeaders)->assertForbidden();
        $this->getJson($outside.$receiptPath, $recovered)->assertNotFound();
        $this->getJson($queue, $recovered)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($portal.$manifest['otherReturnId'], $otherHeaders)->assertOk()->assertJsonPath('lines.0.stateLabel', 'Inspeccionada');
        $detail = $this->getJson($portal.$manifest['returnId'], $ownHeaders)->assertOk()
            ->assertJsonPath('summary.state', 'inspection')->assertJsonPath('lines.0.stateLabel', 'Rechazada');
        $payload = json_encode($detail->json(), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($before, $payload);
        $this->assertStringNotContainsString(MobileReturnEvidenceFixture::SHA256, $payload);
        $this->assertStringNotContainsString($manifest['reason'], $payload);
        $this->assertSame($before, $line->refresh()->evidence_path);
        $this->assertSame([
            'returnRejectionState' => 'inspection', 'returnRejectionLineState' => 'rejected', 'returnRejectionClassification' => 'damaged',
            'returnRejectionReceivedUnits' => 2, 'returnRejectionEvents' => 1, 'returnRejectionReceipts' => 1, 'returnRejectionNewStockMovements' => 0,
            'returnRejectionGoodsReceipts' => 0, 'returnRejectionHeldControl' => 'held', 'returnRejectionEvidencePreserved' => true,
        ], $fixture->audit($proof, true));
        $retired = $fixture->close();
        $this->assertSame(2, $retired['returnRejectionClientsArchived']);
        $this->assertSame(4, $retired['returnRejectionAccountsRetired']);
        $this->assertSame(3, $retired['returnRejectionScopesRetired']);
        $this->assertNotContains(false, MobileReturnEvidenceFixture::audit($line->refresh(), true));
        $this->assertCount(3, Storage::disk('local')->files('return-inspections'));
    }

    private function actor(string $name, string $role, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())
            ->create(['email' => $name.'@mobile-lab.test', 'client_id' => $client?->id, 'active' => true]);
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
