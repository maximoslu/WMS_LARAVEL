<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\MobileSession;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\MobilePortalIncidentCaseLabFixture;
use Tests\TestCase;

final class MobilePortalIncidentCaseLabFixtureTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1';

    private const CASES = self::API.'/portal/incident-cases';

    private const RECEIPTS = self::API.'/portal/incident-case-operations/';

    private const CAPABILITY = 'portal.incident-cases.create';

    private MobilePortalIncidentCaseLabFixture $fixture;

    private User $prototype;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        config([
            'mobile.portal_incident_cases' => true,
            'wms.client_portal_self_service_enabled' => true,
            'wms.client_portal_self_service_pilot_only' => true,
        ]);
        $aurora = Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]);
        $this->prototype = User::factory()->withRole(Role::query()->where('slug', Role::CLIENTE)->sole())
            ->for($aurora)->create(['email' => 'aurora@mobile-lab.test', 'active' => true]);
        $this->fixture = new MobilePortalIncidentCaseLabFixture('RL30DEC32FB');
        Notification::fake();
        Mail::fake();
        Queue::fake();
    }

    public function test_cohort_accredits_only_its_client_and_preserves_audited_evidence_when_access_is_retired(): void
    {
        $manifest = $this->fixture->seed();
        $owner = $this->headers($manifest['ownerLogin']);
        $delegate = $this->headers($manifest['delegateLogin']);
        $control = $this->headers($manifest['controlLogin']);
        $outside = $this->headers($this->prototype->email);
        foreach ([$owner, $delegate] as $headers) {
            $this->getJson(self::API.'/me', $headers)->assertOk()
                ->assertJsonFragment(['key' => self::CAPABILITY, 'clientIds' => [$manifest['clientId']]]);
        }
        foreach ([$control, $outside] as $headers) {
            $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
        }

        $command = ['subject' => $manifest['subject'], 'body' => $manifest['body']];
        $key = (string) Str::uuid();
        $this->postJson(self::CASES, $command, $control + ['Idempotency-Key' => $key])->assertForbidden();
        $this->postJson(self::CASES, $command, $outside + ['Idempotency-Key' => $key])->assertNotFound();
        $receipt = $this->postJson(self::CASES, $command, $owner + ['Idempotency-Key' => $key])->assertCreated()->json();
        $this->deleteJson(self::API.'/auth/sessions/current', [], $owner)->assertNoContent();

        $resumed = $this->headers($manifest['ownerLogin']);
        $this->getJson(self::RECEIPTS.$key, $resumed)->assertOk()->assertExactJson($receipt);
        $this->postJson(self::CASES, $command, $resumed + ['Idempotency-Key' => $key])->assertCreated()->assertExactJson($receipt);
        $this->getJson(self::RECEIPTS.$key, $delegate)->assertNotFound();
        $this->assertSame([
            'cases' => 1, 'messages' => 1, 'receipts' => 1, 'auditEvents' => 1, 'stockEffects' => 0, 'notices' => 0,
        ], $this->fixture->audit());

        $this->assertSame(['retiredClients' => 1, 'retiredAccounts' => 3, 'revokedSessions' => 3], $this->fixture->close());
        $this->assertSame(['retiredClients' => 1, 'retiredAccounts' => 3, 'revokedSessions' => 0], $this->fixture->close());
        $this->getJson(self::RECEIPTS.$key, $resumed)->assertUnauthorized();
        $cohortActors = User::query()->where('client_id', $manifest['clientId'])->pluck('id');
        $this->assertSame(0, MobileSession::query()->whereIn('user_id', $cohortActors)->whereNull('revoked_at')->count());
        $this->assertSame(0, User::query()->where('client_id', $manifest['clientId'])->where('active', true)->count());
        $this->assertDatabaseHas('clients', ['id' => $manifest['clientId'], 'active' => false, 'portal_self_service_pilot_enabled' => false]);
        $this->getJson(self::API.'/me', $outside)->assertOk();
        $this->assertDatabaseCount('portal_cases', 1);
        $this->assertDatabaseCount('portal_case_messages', 1);
        $this->assertDatabaseCount('mobile_portal_incident_case_receipts', 1);
        Notification::assertNothingSent();
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
    }

    public function test_audit_rejects_an_incident_notice_for_another_account_and_cleanup_remains_available(): void
    {
        $manifest = $this->fixture->seed();
        $headers = $this->headers($manifest['delegateLogin']) + ['Idempotency-Key' => (string) Str::uuid()];
        $receipt = $this->postJson(self::CASES, ['subject' => $manifest['subject'], 'body' => $manifest['body']], $headers)
            ->assertCreated()->json();
        $this->assertSame(1, $this->fixture->audit()['cases']);
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(), 'type' => 'Prueba sintética',
            'notifiable_type' => $this->prototype->getMorphClass(), 'notifiable_id' => $this->prototype->id,
            'data' => json_encode(['reference' => $receipt['subjectId']], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        try {
            $this->fixture->audit();
            $this->fail('El auditor debe rechazar un aviso vinculado al caso.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Se detectó un aviso', $exception->getMessage());
        } finally {
            $this->assertSame(3, $this->fixture->close()['retiredAccounts']);
        }
    }

    public function test_fixture_requires_an_unoccupied_pilot_without_changing_existing_accreditations(): void
    {
        $this->prototype->client->forceFill(['portal_self_service_pilot_enabled' => true])->save();

        try {
            $this->fixture->seed();
            $this->fail('La cohorte no debe empezar con otro cliente acreditado.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('cliente activo acreditado', $exception->getMessage());
        }
        $this->assertTrue($this->prototype->client->fresh()->portal_self_service_pilot_enabled);
        $this->assertDatabaseCount('clients', 1);
        $this->assertDatabaseCount('users', 1);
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
