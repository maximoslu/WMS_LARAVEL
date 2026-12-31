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
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\MobileReturnEvidenceFixture;
use Tests\Support\MobileReturnEvidenceReadFixture;
use Tests\TestCase;

final class MobileReturnEvidenceReadFixtureTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_evidence_reads_preserve_the_scoped_cases_stock_and_original_bytes(): void
    {
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        Storage::fake('local');
        Storage::fake('public');
        Queue::fake();
        $this->seed(RoleSeeder::class);
        config([
            'mobile.variant' => 'grouped', 'mobile.return_hold' => true, 'mobile.return_evidence_read' => true,
            'wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => false,
        ]);
        $admin = $this->actor('administracion', Role::ADMINISTRACION);
        $operator = $this->actor('almacen', Role::ALMACEN);
        $otherOperator = $this->actor('almacen2', Role::ALMACEN);
        $this->actor('aurora', Role::CLIENTE, Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]));

        $fixture = new MobileReturnEvidenceReadFixture('RL31DEC58B1234');
        $manifest = $fixture->seed();
        $this->assertSame(30, strlen($manifest['dispatchReference']));
        $baseline = $manifest['baseline'];
        $this->assertSame(2, $fixture->audit($baseline)['returnEvidenceReadFiles']);

        $adminHeaders = $this->headers($admin);
        $operatorHeaders = $this->headers($operator);
        $otherHeaders = $this->headers($otherOperator);
        $owner = $this->headers(User::query()->where('email', $manifest['ownerLogin'])->sole());
        $return = '/api/mobile/v1/returns';
        $path = $return.'/'.$manifest['returnId'].'/lines/'.$manifest['lineId'].'/evidence-content';
        $other = $return.'/'.$manifest['otherReturnId'].'/lines/'.$manifest['otherLineId'].'/evidence-content';
        $pair = http_build_query(['clientId' => $manifest['clientId'], 'warehouseId' => $manifest['warehouseId']]);
        $this->getJson('/api/mobile/v1/me', $adminHeaders)->assertOk()->assertJsonFragment(['key' => 'returns.evidence.read']);
        $this->getJson('/api/mobile/v1/me', $operatorHeaders)->assertOk()->assertJsonFragment(['key' => 'returns.evidence.read']);
        $this->getJson('/api/mobile/v1/me', $owner)->assertOk()->assertJsonMissing(['key' => 'returns.evidence.read']);
        $this->getJson($return.'/hold-queue?'.$pair, $adminHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseId', $manifest['returnId'])->assertJsonPath('items.0.lineId', $manifest['lineId'])
            ->assertJsonPath('items.0.classification', 'damaged')->assertJsonPath('items.0.expectedUnits', 3)
            ->assertJsonPath('items.0.receivedUnits', 2)->assertJsonPath('items.0.evidenceRecorded', true)->assertJsonMissingPath('items.0.evidencePath');
        $this->getJson($return.'/hold-locations?'.$pair, $adminHeaders)->assertOk()->assertJsonCount(0, 'items');

        foreach ([$adminHeaders, $operatorHeaders] as $headers) {
            $response = $this->get($path, $headers)->assertOk()
                ->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Length', (string) $manifest['fileBytes'])
                ->assertHeader('Content-Disposition', 'attachment; filename="evidencia.pdf"')->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control', ''));
            $this->assertSame(MobileReturnEvidenceFixture::bytes(), $response->getContent());
            $this->assertSame($manifest['fileSha256'], hash('sha256', $response->getContent()));
        }
        $this->getJson($other, $adminHeaders)->assertNotFound();
        $this->getJson($other, $operatorHeaders)->assertNotFound();
        $this->getJson($path, $otherHeaders)->assertNotFound();
        $this->getJson($path, $owner)->assertForbidden();
        $this->getJson($path)->assertUnauthorized();
        $this->getJson('/api/mobile/v1/portal/returns/'.$manifest['returnId'], $owner)->assertOk()
            ->assertJsonPath('lines.0.stateLabel', 'Inspeccionada')->assertJsonMissingPath('lines.0.evidencePath');

        $this->assertSame([
            'returnEvidenceReadConsumerStarted' => true, 'returnEvidenceReadFiles' => 2, 'returnEvidenceReadFileBytes' => 606,
            'returnEvidenceReadNewEvents' => 0, 'returnEvidenceReadReceipts' => 0,
            'returnEvidenceReadNewStockMovements' => 0, 'returnEvidenceReadGoodsReceipts' => 0,
        ], $fixture->audit($baseline, true));
        $retired = $fixture->close();
        $this->assertSame(2, $retired['returnEvidenceReadClientsArchived']);
        $this->assertSame(4, $retired['returnEvidenceReadAccountsRetired']);
        $this->assertSame(3, $retired['returnEvidenceReadScopesRetired']);
        $this->assertNotContains(false, MobileReturnEvidenceFixture::audit(ReturnLine::query()->findOrFail($manifest['lineId']), true));
        $this->assertCount(2, Storage::disk('local')->files('return-inspections'));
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
