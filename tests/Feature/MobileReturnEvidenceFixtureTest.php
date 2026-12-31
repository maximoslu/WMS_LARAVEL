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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\MobileReturnEvidenceFixture;
use Tests\Support\MobileSupervisorReturnAuthorizationFixture;
use Tests\TestCase;

final class MobileReturnEvidenceFixtureTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_pdf_stays_linked_to_the_single_scoped_inspection_and_its_receipt(): void
    {
        Queue::fake();
        Storage::fake('local');
        Storage::fake('public');
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config([
            'mobile.variant' => 'grouped', 'mobile.return_inspection_evidence' => true, 'mobile.return_inspection' => false,
            'wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => false,
        ]);
        $admin = $this->actor('administracion', Role::ADMINISTRACION);
        $worker = $this->actor('almacen', Role::ALMACEN);
        $otherWorker = $this->actor('almacen2', Role::ALMACEN);
        $this->actor('aurora', Role::CLIENTE, Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]));

        $fixture = new MobileSupervisorReturnAuthorizationFixture('RL31DEC51B1234', action: 'inspect_evidence');
        $manifest = $fixture->seed();
        $this->assertSame(30, strlen($manifest['dispatchReference']));
        $proof = $manifest['baseline'];
        $this->assertSame('pending', $fixture->audit($proof, false)['returnInspectionEvidenceLineState']);
        $workerHeaders = $this->headers($worker);
        $adminHeaders = $this->headers($admin);
        $foreignHeaders = $this->headers($otherWorker);
        $owner = $this->headers(User::query()->where('email', $manifest['ownerLogin'])->sole());
        $otherOwner = $this->headers(User::query()->where('email', $manifest['otherOwnerLogin'])->sole());
        $root = '/api/mobile/v1/returns';
        $portal = '/api/mobile/v1/portal/returns/';
        $path = $root.'/'.$manifest['returnId'].'/lines/'.$manifest['lineId'];
        $outside = $root.'/'.$manifest['otherReturnId'].'/lines/'.$manifest['otherLineId'];
        $queue = $root.'/inspection-queue?'.http_build_query(['clientId' => $manifest['clientId'], 'warehouseId' => $manifest['warehouseId']]);
        $outsideQueue = $root.'/inspection-queue?'.http_build_query([
            'clientId' => $manifest['otherClientId'], 'warehouseId' => $manifest['otherWarehouseId'],
        ]);
        $this->getJson('/api/mobile/v1/me', $workerHeaders)->assertOk()->assertJsonFragment(['key' => 'returns.inspect.evidence']);
        $this->getJson($queue, $adminHeaders)->assertForbidden();
        $this->getJson($outsideQueue, $workerHeaders)->assertNotFound();
        $this->getJson($outsideQueue, $foreignHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseId', $manifest['otherReturnId'])->assertJsonPath('items.0.lineId', $manifest['otherLineId']);
        $item = $this->getJson($queue, $workerHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.lineId', $manifest['lineId'])->assertJsonPath('items.0.lot', $manifest['lot'])
            ->assertJsonPath('items.0.expectedUnits', 3)->assertJsonPath('items.0.receivedUnits', 2)->json('items.0');
        $upload = UploadedFile::fake()->createWithContent('inspeccion-sintetica.pdf', MobileReturnEvidenceFixture::bytes());
        $this->assertSame('application/pdf', $upload->getMimeType());
        $this->assertSame(MobileReturnEvidenceFixture::SIZE, $upload->getSize());
        $data = [
            'metadata' => json_encode([
                'precondition' => $item['precondition'], 'reason' => $manifest['reason'], 'classification' => $manifest['classification'], 'lot' => $manifest['lot'],
            ], JSON_THROW_ON_ERROR),
            'evidence' => $upload,
        ];
        $key = (string) Str::uuid();
        $headers = ['Accept' => 'application/json', 'Content-Type' => 'multipart/form-data; boundary=return-fixture', 'Idempotency-Key' => $key];
        $this->post($outside.'/inspect-with-evidence', $data, $workerHeaders + $headers)->assertNotFound();
        $this->post($path.'/inspect-with-evidence', $data, $adminHeaders + $headers)->assertForbidden();
        $receipt = $this->post($path.'/inspect-with-evidence', $data, $workerHeaders + $headers)->assertOk()->json();
        $this->deleteJson('/api/mobile/v1/auth/sessions/current', [], $workerHeaders)->assertNoContent();
        $recovery = $this->headers($worker);
        $operation = '/evidence-inspection-operations/'.$key;
        $this->getJson($path.$operation, $recovery)->assertOk()->assertExactJson($receipt)->assertJsonPath('operationKey', $key)
            ->assertJsonPath('correlationId', $key)->assertJsonPath('caseId', $manifest['returnId'])->assertJsonPath('lineId', $manifest['lineId'])
            ->assertJsonPath('state', 'inspected')->assertJsonPath('classification', 'damaged')->assertJsonPath('evidenceRecorded', true)
            ->assertJsonMissingPath('evidencePath')->assertJsonMissingPath('evidenceHash')->assertJsonMissingPath('evidenceMime');
        $this->getJson($outside.$operation, $recovery)->assertNotFound();
        $this->getJson($path.$operation, $adminHeaders)->assertForbidden();
        $this->getJson($path.$operation, $owner)->assertForbidden();
        $line = ReturnLine::query()->findOrFail($manifest['lineId']);
        $detail = $this->getJson($portal.$manifest['returnId'], $owner)->assertOk()->assertJsonPath('summary.state', 'inspection')
            ->assertJsonPath('lines.0.receivedUnits', 2)->assertJsonPath('lines.0.stateLabel', 'Inspeccionada')
            ->assertJsonMissingPath('lines.0.evidencePath')->assertJsonMissingPath('lines.0.evidenceMime')->assertJsonMissingPath('lines.0.evidenceHash')
            ->assertDontSee($manifest['reason']);
        $portalPayload = json_encode($detail->json(), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $this->assertFalse(str_contains($portalPayload, $line->evidence_path), 'El Portal no debe devolver la ruta de evidencia.');
        $this->assertFalse(str_contains($portalPayload, MobileReturnEvidenceFixture::SHA256), 'El Portal no debe devolver el digest de evidencia.');
        $this->assertFalse(str_contains($portalPayload, 'application/pdf'), 'El Portal no debe devolver el tipo de la evidencia.');
        $this->getJson($portal.$manifest['otherReturnId'], $otherOwner)->assertOk()->assertJsonPath('lines.0.stateLabel', 'Pendiente de inspección');
        $this->assertSame([
            'returnInspectionEvidenceState' => 'inspection', 'returnInspectionEvidenceUnits' => 3, 'returnInspectionEvidenceEvents' => 1,
            'returnInspectionEvidenceReceipts' => 1, 'returnInspectionEvidenceNewStockMovements' => 0, 'returnInspectionEvidenceGoodsReceipts' => 0,
            'returnInspectionEvidenceRequiresClientDecision' => true, 'returnInspectionEvidenceReceivedUnits' => 2,
            'returnInspectionEvidenceLineState' => 'inspected', 'returnInspectionEvidenceClassification' => 'damaged',
            'returnInspectionEvidenceStored' => true,
        ], $fixture->audit($proof, true));

        $retired = $fixture->close();
        $this->assertSame(2, $retired['returnInspectionEvidenceClientsArchived']);
        $this->assertSame(4, $retired['returnInspectionEvidenceAccountsRetired']);
        $this->assertSame(4, $retired['returnInspectionEvidenceScopesRetired']);
        $this->assertCount(1, Storage::disk('local')->allFiles('return-inspections'));
        $this->assertNotContains(false, MobileReturnEvidenceFixture::audit($line->refresh(), true));
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('goods_receipts', 0);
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
