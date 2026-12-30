<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Jobs\ProcessMerchandiseRequestSubmittedNotificationsJob;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\MobilePortalDraftEditLabFixture;
use Tests\TestCase;

final class MobilePortalDraftEditLabFixtureTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1/portal';

    private MobilePortalDraftEditLabFixture $fixture;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        config(['mobile.portal_drafts' => true, 'mobile.portal_draft_edit' => true]);
        $aurora = Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]);
        $brisa = Client::factory()->create(['code' => 'MOB-BRISA', 'active' => true]);
        foreach ([
            ['administracion', Role::ADMINISTRACION, null],
            ['aurora', Role::CLIENTE, $aurora->id],
            ['brisa', Role::CLIENTE, $brisa->id],
        ] as [$account, $role, $clientId]) {
            User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
                'email' => $account.'@mobile-lab.test', 'client_id' => $clientId, 'active' => true,
                'portal_permissions' => null,
            ]);
        }

        Queue::fake();
        $this->fixture = new MobilePortalDraftEditLabFixture('RL30DEC32F8');
    }

    public function test_fixture_audits_one_owner_edit_and_receipt_without_stock_or_external_effects(): void
    {
        $manifest = $this->fixture->seed();
        Queue::fake();
        Notification::fake();
        $draft = self::API.'/order-drafts/'.$manifest['draftEditId'];
        $other = self::API.'/order-drafts/'.$manifest['draftEditOtherId'];
        $aurora = $this->headers('aurora');
        $brisa = $this->headers('brisa');
        $this->getJson($draft, $aurora)->assertOk()
            ->assertJsonPath('reference', $manifest['draftEditReference'])->assertJsonPath('lines.0.sku', $manifest['draftEditSku']);
        $this->getJson($other, $brisa)->assertOk()->assertJsonPath('reference', $manifest['draftEditOtherReference']);
        $this->getJson($draft.'/edit-state', $brisa)->assertNotFound();
        $this->getJson($other.'/edit-state', $aurora)->assertNotFound();

        $intent = $this->intent($draft, $aurora, $manifest['draftEditNote']);
        $key = (string) Str::uuid();
        $this->postJson($draft.'/edits', $intent, $brisa + ['Idempotency-Key' => (string) Str::uuid()])->assertNotFound();
        $this->postJson($other.'/edits', $intent, $aurora + ['Idempotency-Key' => (string) Str::uuid()])->assertNotFound();
        $receipt = $this->postJson($draft.'/edits', $intent, $aurora + ['Idempotency-Key' => $key])->assertOk()->json();
        $this->postJson($draft.'/edits', $intent, $aurora + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($receipt);
        $this->postJson($draft.'/edits', $intent, $aurora + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertConflict()->assertJsonPath('code', 'draft_version_conflict');
        $operation = self::API.'/order-draft-edit-operations/'.$key;
        $this->getJson($operation, $this->headers('aurora'))->assertOk()->assertExactJson($receipt);
        $this->getJson($operation, $brisa)->assertNotFound();

        $this->assertSame([
            'draftEdits' => 1, 'draftEditReceipts' => 1, 'draftEditReservations' => 0, 'draftEditShipments' => 0, 'draftEditNotices' => 0,
        ], $this->fixture->audit($manifest['draftEditAuditSha256']));
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('mobile_portal_draft_receipts', 0);
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_audit_rejects_a_submission_notice_for_the_edited_draft(): void
    {
        $manifest = $this->fixture->seed();
        $draft = self::API.'/order-drafts/'.$manifest['draftEditId'];
        $aurora = $this->headers('aurora');
        $this->postJson($draft.'/edits', $this->intent($draft, $aurora, $manifest['draftEditNote']), $aurora + [
            'Idempotency-Key' => (string) Str::uuid(),
        ])->assertOk();

        $job = new ProcessMerchandiseRequestSubmittedNotificationsJob((int) $manifest['draftEditId']);
        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => json_encode(['displayName' => $job::class, 'data' => ['command' => serialize($job)]], JSON_THROW_ON_ERROR),
            'attempts' => 0, 'available_at' => now()->timestamp, 'created_at' => now()->timestamp,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Se detectaron reservas, expediciones o avisos vinculados al borrador sintético.');
        $this->fixture->audit($manifest['draftEditAuditSha256']);
    }

    private function intent(string $draft, array $headers, string $note): array
    {
        $state = $this->getJson($draft.'/edit-state', $headers)->assertOk()
            ->assertJsonCount(1, 'draft.lines')->assertJsonPath('draft.lines.0.quantity', 5)->json();
        $state['draft']['notes'] = $note;

        return ['version' => $state['version'], 'draft' => $state['draft']];
    }

    private function headers(string $account): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $account.'@mobile-lab.test', 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
