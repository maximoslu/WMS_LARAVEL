<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\PortalCase;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

final class MobilePortalIncidentCaseTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1';

    private const CASES = self::API.'/portal/incident-cases';

    private const RECEIPTS = self::API.'/portal/incident-case-operations/';

    private const CAPABILITY = 'portal.incident-cases.create';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        Mail::fake();
        Notification::fake();
        Queue::fake();
        Http::preventStrayRequests();
    }

    public function test_owner_creates_one_case_and_can_recover_the_same_receipt_after_signing_in_again(): void
    {
        config(['mobile.portal_incident_cases' => true, 'wms.client_portal_self_service_enabled' => true]);
        $aurora = Client::factory()->create(['active' => true]);
        $brisa = Client::factory()->create(['active' => true]);
        $owner = $this->actor($aurora);
        $peer = $this->actor($aurora);
        $other = $this->actor($brisa);
        $entry = GoodsReceipt::factory()->for($aurora)->create(['has_incident' => false]);
        $original = $entry->fresh()->getAttributes();
        $ownerHeaders = $this->headers($owner);
        $key = (string) Str::uuid();
        $headers = $ownerHeaders + ['Idempotency-Key' => $key];
        $command = ['subject' => 'Embalaje en una recepción', 'body' => "Observación sintética.\nRevisar el embalaje exterior."];

        $this->getJson(self::API.'/me', $headers)->assertOk()
            ->assertJsonFragment(['key' => self::CAPABILITY, 'clientIds' => [(string) $aurora->id]]);
        $first = $this->postJson(self::CASES, $command, $headers)->assertCreated()
            ->assertJsonPath('key', $key)->assertJsonPath('operation', 'portal.incident-case.create')->assertJsonPath('state', 'completed')
            ->assertJsonMissingPath('body')->assertJsonMissingPath('subject')->json();
        $case = PortalCase::query()->sole();
        $this->assertSame($case->public_id, $first['subjectId']);
        $this->assertSame('incident', $case->category);
        $this->assertSame('open', $case->status);
        $this->assertSame($owner->id, $case->opened_by);
        $this->assertSame($aurora->id, $case->client_id);
        $this->assertNull($case->return_public_id);
        $this->assertSame($command['subject'], $case->subject);
        $message = $case->messages()->sole();
        $this->assertSame($owner->id, $message->author_id);
        $this->assertSame($command['body'], $message->body);
        $this->assertNull($message->attachment_path);
        $this->assertFalse((bool) $message->from_staff);

        $this->postJson(self::CASES, array_reverse($command, true), $headers)->assertCreated()->assertExactJson($first);
        $this->postJson(self::CASES, array_replace($command, ['body' => 'Otro texto']), $headers)
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->deleteJson(self::API.'/auth/sessions/current', [], $ownerHeaders)->assertNoContent();
        $this->getJson(self::RECEIPTS.$key, $headers)->assertUnauthorized();
        $this->getJson(self::RECEIPTS.$key, $this->headers($owner))->assertOk()->assertExactJson($first);
        foreach ([$peer, $other] as $differentActor) {
            $different = $this->headers($differentActor);
            $this->getJson(self::RECEIPTS.$key, $different)->assertNotFound();
            $this->postJson(self::CASES, $command, $different + ['Idempotency-Key' => $key])->assertNotFound();
        }

        $this->assertDatabaseCount('portal_cases', 1);
        $this->assertDatabaseCount('portal_case_messages', 1);
        $this->assertDatabaseCount('mobile_portal_incident_case_receipts', 1);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'mobile_portal_incident_case_created', 'auditable_id' => $case->id,
            'correlation_id' => $first['correlationId'], 'new_values' => null, 'metadata' => null,
        ]);
        $this->assertSame($original, $entry->fresh()->getAttributes());
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('stock_reservations', 0);
        $this->assertDatabaseCount('goods_dispatches', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('notification_deliveries', 0);
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
        Mail::assertNothingOutgoing();
        Http::assertNothingSent();
    }

    public function test_mobile_respects_the_web_self_service_gate_pilot_and_cases_delegation(): void
    {
        $client = Client::factory()->create(['active' => true, 'portal_self_service_pilot_enabled' => false]);
        $owner = $this->actor($client);
        $delegate = $this->actor($client, ['cases']);
        $withoutCases = $this->actor($client, ['reports']);
        $staff = $this->actor($client, role: Role::ADMINISTRACION);
        $key = (string) Str::uuid();
        $command = ['subject' => 'Solicitud sintética', 'body' => 'Revisar el embalaje.'];
        $ownerHeaders = $this->headers($owner) + ['Idempotency-Key' => $key];
        $delegatedHeaders = $this->headers($delegate) + ['Idempotency-Key' => $key];

        $this->postJson(self::CASES, $command, $ownerHeaders)->assertNotFound();
        config(['mobile.portal_incident_cases' => true]);
        $this->postJson(self::CASES, $command, $ownerHeaders)->assertNotFound();
        config(['wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => true]);
        $this->getJson(self::API.'/me', $ownerHeaders)->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
        $this->postJson(self::CASES, $command, $delegatedHeaders)->assertNotFound();
        $this->assertDatabaseCount('portal_cases', 0);

        $client->forceFill(['portal_self_service_pilot_enabled' => true])->save();
        $denied = $this->headers($withoutCases) + ['Idempotency-Key' => $key];
        $this->getJson(self::API.'/me', $denied)->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
        $this->postJson(self::CASES, $command, $denied)->assertForbidden();
        $this->postJson(self::CASES, $command, $this->headers($staff) + ['Idempotency-Key' => $key])->assertForbidden();
        $this->getJson(self::API.'/me', $delegatedHeaders)->assertOk()
            ->assertJsonFragment(['key' => self::CAPABILITY, 'clientIds' => [(string) $client->id]])
            ->assertJsonMissing(['key' => 'documents.read']);
        $receipt = $this->postJson(self::CASES, $command, $delegatedHeaders)->assertCreated()->json();
        $this->getJson(self::RECEIPTS.$key, $delegatedHeaders)->assertOk()->assertExactJson($receipt);
        $this->getJson(self::RECEIPTS.$key, $ownerHeaders)->assertNotFound();
        $this->assertDatabaseHas('portal_cases', ['client_id' => $client->id, 'opened_by' => $delegate->id, 'category' => 'incident']);

        $client->forceFill(['portal_self_service_pilot_enabled' => false])->save();
        $this->getJson(self::RECEIPTS.$key, $delegatedHeaders)->assertNotFound();
        $client->forceFill(['portal_self_service_pilot_enabled' => true])->save();
        $delegate->update(['portal_permissions' => ['reports']]);
        $this->getJson(self::RECEIPTS.$key, $delegatedHeaders)->assertForbidden();
        $this->postJson(self::CASES, $command, $delegatedHeaders)->assertForbidden();
        $this->assertDatabaseCount('portal_cases', 1);
        $this->assertDatabaseCount('mobile_portal_incident_case_receipts', 1);
    }

    public function test_mobile_rejects_fields_that_could_change_category_link_a_document_or_set_an_untrusted_owner(): void
    {
        config(['mobile.portal_incident_cases' => true, 'wms.client_portal_self_service_enabled' => true]);
        $client = Client::factory()->create(['active' => true]);
        $headers = $this->headers($this->actor($client)) + ['Idempotency-Key' => (string) Str::uuid()];
        $command = ['subject' => 'Prueba', 'body' => 'Texto de prueba'];
        foreach (['client_id' => $client->id, 'category' => 'service', 'receiptId' => 'entrada-123', 'attachment' => 'privado.pdf'] as $field => $value) {
            $this->postJson(self::CASES, $command + [$field => $value], $headers)->assertUnprocessable();
        }
        $this->postJson(self::CASES, ['subject' => '  ', 'body' => ''], $headers)->assertUnprocessable()
            ->assertJsonFragment(['invalidFields' => ['subject', 'body']]);
        $this->postJson(self::CASES, ['subject' => str_repeat('a', 161), 'body' => str_repeat('b', 6001)], $headers)
            ->assertUnprocessable();
        $this->assertDatabaseCount('portal_cases', 0);
        $this->assertDatabaseCount('portal_case_messages', 0);
        $this->assertDatabaseCount('mobile_portal_incident_case_receipts', 0);
    }

    public function test_failed_completion_rolls_back_the_case_message_and_receipt_together(): void
    {
        config(['mobile.portal_incident_cases' => true, 'wms.client_portal_self_service_enabled' => true]);
        $actor = $this->actor(Client::factory()->create(['active' => true]));
        $headers = $this->headers($actor) + ['Idempotency-Key' => (string) Str::uuid()];
        $this->mock(AuditLogService::class)
            ->shouldReceive('record')->once()->andThrow(new RuntimeException('Fallo sintético del registro de auditoría.'));

        $this->postJson(self::CASES, ['subject' => 'Prueba', 'body' => 'Texto de prueba'], $headers)->assertStatus(500);
        $this->assertDatabaseCount('portal_cases', 0);
        $this->assertDatabaseCount('portal_case_messages', 0);
        $this->assertDatabaseCount('mobile_portal_incident_case_receipts', 0);
    }

    private function actor(Client $client, ?array $grants = null, string $role = Role::CLIENTE): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
            'client_id' => $client->id, 'active' => true, 'portal_permissions' => $grants,
        ]);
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
