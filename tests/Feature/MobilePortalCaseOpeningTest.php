<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\PortalCase;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobilePortalCaseOpening;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

final class MobilePortalCaseOpeningTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1';

    private const OPEN = self::API.'/portal/incident-cases/open';

    private const RECEIPTS = 'mobile_portal_case_opening_receipts';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        Storage::fake('local');
        Mail::fake();
        Queue::fake();
        Http::preventStrayRequests();
        config([
            'mobile.variant' => 'grouped', 'mobile.portal_cases_read' => true, 'mobile.portal_case_opening' => true,
            'wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => true,
        ]);
    }

    public function test_a_delegate_opens_one_case_with_the_web_category_and_recovers_its_own_stable_receipt(): void
    {
        $client = $this->client();
        $owner = $this->actor($client);
        $delegate = $this->actor($client, ['cases']);
        $headers = $this->headers($delegate);
        $ownerHeaders = $this->headers($owner);
        $key = (string) Str::uuid();
        $write = $headers + ['Idempotency-Key' => $key];
        $operation = $this->operation($client, $key);
        $input = ['category' => 'service'] + $this->input($client);

        foreach ([$headers, $ownerHeaders] as $allowed) {
            $this->getJson(self::API.'/me', $allowed)->assertOk()->assertJsonFragment([
                'key' => MobilePortalCaseOpening::CAPABILITY, 'clientIds' => [(string) $client->id],
            ]);
        }
        $this->getJson($operation, $headers)->assertNotFound();
        $receipt = $this->postJson(self::OPEN, $input, $write)->assertCreated()->json();
        $case = PortalCase::query()->where('public_id', $receipt['caseId'])->sole();
        $this->assertSame([
            'operationKey' => $key, 'clientId' => (string) $client->id, 'caseId' => $case->public_id,
            'category' => 'service', 'caseState' => 'open', 'state' => 'completed',
            'recordedAt' => $case->created_at->utc()->toIso8601ZuluString(), 'correlationId' => $key,
        ], $receipt);
        $this->assertSame($delegate->id, $case->opened_by);
        $this->assertNull($case->assigned_to);
        $this->assertNull($case->return_public_id);
        $this->assertSame('service', $case->category);
        $this->assertSame('open', $case->status);
        $this->assertSame($input['subject'], $case->subject);
        $message = $case->messages()->sole();
        $this->assertSame($delegate->id, $message->author_id);
        $this->assertFalse($message->from_staff);
        $this->assertSame($input['body'], $message->body);
        $this->assertNull($message->attachment_path);
        $this->assertNull($message->attachment_name);
        $this->assertDatabaseHas(self::RECEIPTS, [
            'operation_key' => $key, 'actor_id' => $delegate->id, 'client_id' => $client->id,
            'portal_case_id' => $case->id, 'category' => 'service',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'mobile_portal_case_opened', 'source' => 'mobile_lab', 'correlation_id' => $key,
            'auditable_id' => $case->id, 'client_id' => $client->id, 'user_id' => $delegate->id,
            'metadata' => null, 'new_values' => null,
        ]);

        $this->getJson(self::API.'/portal/incident-cases', $ownerHeaders)->assertOk()->assertJsonPath('items.0.id', $case->public_id);
        $this->getJson(self::API.'/portal/incident-cases/'.$case->public_id, $ownerHeaders)->assertOk()
            ->assertJsonPath('items.0.body', $input['body'])->assertJsonPath('items.0.origin', 'client');
        $this->getJson($operation, $ownerHeaders)->assertNotFound();
        $this->postJson(self::OPEN, $input, $ownerHeaders + ['Idempotency-Key' => $key])->assertNotFound();
        $case->update(['status' => 'resolved']);
        $this->deleteJson(self::API.'/auth/sessions/current', [], $headers)->assertNoContent();
        $this->getJson($operation, $headers)->assertUnauthorized();
        $resumed = $this->headers($delegate);
        $this->getJson($operation, $resumed)->assertOk()->assertExactJson($receipt);
        $write = $resumed + ['Idempotency-Key' => $key];
        $this->postJson(self::OPEN, $input, $write)->assertCreated()->assertExactJson($receipt);
        $this->postJson(self::OPEN, ['category' => 'question'] + $input, $write)
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson(self::OPEN, ['subject' => 'Asunto cambiado'] + $input, $write)->assertConflict();
        $this->postJson(self::OPEN, ['body' => 'Texto cambiado'] + $input, $write)->assertConflict();
        $this->assertSame('resolved', $case->refresh()->status);
        $this->assertDatabaseCount('portal_cases', 1);
        $this->assertDatabaseCount('portal_case_messages', 1);
        $this->assertDatabaseCount(self::RECEIPTS, 1);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'mobile_portal_case_opened')->count());
        $this->assertNoOperationalEffects();
    }

    public function test_authority_follows_the_live_client_and_delegation_when_creating_and_recovering(): void
    {
        $client = $this->client();
        $other = $this->client();
        $owner = $this->actor($client);
        $delegate = $this->actor($client, ['reports']);
        $outside = $this->actor($other);
        $warehouse = User::factory()->withRole(Role::query()->where('slug', Role::ALMACEN)->sole())->create();
        $key = (string) Str::uuid();
        $headers = $this->headers($owner);
        $write = $headers + ['Idempotency-Key' => $key];
        $operation = $this->operation($client, $key);
        $input = $this->input($client);

        foreach ([$delegate, $warehouse] as $denied) {
            $control = $this->headers($denied);
            $this->getJson(self::API.'/me', $control)->assertOk()->assertJsonMissing(['key' => MobilePortalCaseOpening::CAPABILITY]);
            $this->getJson($operation, $control)->assertForbidden();
            $this->postJson(self::OPEN, $input, $control + ['Idempotency-Key' => $key])->assertForbidden();
        }
        $outsideHeaders = $this->headers($outside);
        $this->getJson($operation, $outsideHeaders)->assertNotFound();
        $this->postJson(self::OPEN, $input, $outsideHeaders + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson(self::OPEN, ['clientId' => (string) $other->id] + $input, $write)->assertNotFound();
        $client->forceFill(['portal_self_service_pilot_enabled' => false])->save();
        $this->postJson(self::OPEN, $input, $write)->assertNotFound();
        $client->forceFill(['portal_self_service_pilot_enabled' => true])->save();
        config(['mobile.portal_cases_read' => false]);
        $this->postJson(self::OPEN, $input, $write)->assertNotFound();
        config(['mobile.portal_cases_read' => true, 'mobile.portal_case_opening' => false]);
        $this->postJson(self::OPEN, $input, $write)->assertNotFound();
        $this->assertDatabaseCount('portal_cases', 0);

        config(['mobile.portal_case_opening' => true]);
        $this->postJson(self::OPEN, $input, $write)->assertCreated()->assertJsonPath('category', 'question');
        $owner->forceFill(['portal_permissions' => ['reports']])->save();
        $this->getJson($operation, $headers)->assertForbidden();
        $owner->forceFill(['portal_permissions' => null, 'client_id' => $other->id])->save();
        $this->getJson($operation, $headers)->assertNotFound();
        $this->getJson($this->operation($other, $key), $headers)->assertNotFound();
        $this->postJson(self::OPEN, $input, $headers + ['Idempotency-Key' => (string) Str::uuid()])->assertNotFound();
        $this->assertDatabaseCount('portal_cases', 1);
        $this->assertDatabaseCount(self::RECEIPTS, 1);
        $this->assertNoOperationalEffects();
    }

    public function test_input_limits_follow_web_and_existing_incident_creation_and_receipts_keep_their_contract(): void
    {
        $client = $this->client();
        $owner = $this->actor($client);
        $headers = $this->headers($owner);
        $key = (string) Str::uuid();
        $write = $headers + ['Idempotency-Key' => $key];
        $input = ['category' => 'incident'] + $this->input($client);
        foreach ([
            ['category' => 'other'], ['subject' => str_repeat('ñ', 161)], ['body' => str_repeat('a', 6001)],
            ['subject' => ' '], ['clientId' => $client->id], ['return_public_id' => (string) Str::uuid()],
            ['attachment' => 'documento'], ['status' => 'resolved'],
        ] as $invalid) {
            $this->postJson(self::OPEN, $invalid + $input, $write, JSON_UNESCAPED_UNICODE)->assertUnprocessable();
        }
        $this->postJson(self::OPEN, ['body' => str_repeat('ñ', 4500)] + $input, $write, JSON_UNESCAPED_UNICODE)->assertStatus(413);
        $this->postJson(self::OPEN, $input, $headers + ['Idempotency-Key' => 'bad'])->assertUnprocessable()
            ->assertJsonPath('code', 'invalid_idempotency_key');
        $this->assertDatabaseCount(self::RECEIPTS, 0);
        $this->assertDatabaseCount('portal_case_messages', 0);
        $this->getJson($this->operation($client, $key).'&subject=otro', $headers)->assertUnprocessable();
        $this->postJson(self::OPEN, ['subject' => str_repeat('🧪', 160), 'body' => str_repeat('a', 6000)] + $input, $write, JSON_UNESCAPED_UNICODE)
            ->assertCreated()->assertJsonPath('category', 'incident');

        config(['mobile.portal_incident_cases' => true]);
        $legacy = $this->postJson(self::API.'/portal/incident-cases', ['subject' => 'Incidencia específica', 'body' => 'Descripción.'], $write)
            ->assertCreated()->assertJsonPath('operation', 'portal.incident-case.create')->assertJsonMissingPath('category')->json();
        $this->getJson(self::API.'/portal/incident-case-operations/'.$key, $headers)->assertOk()->assertExactJson($legacy);
        $this->getJson($this->operation($client, $key), $headers)->assertOk()->assertJsonPath('category', 'incident')
            ->assertJsonMissingPath('subjectId');
        $this->assertDatabaseCount('mobile_portal_incident_case_receipts', 1);
        $this->assertDatabaseCount(self::RECEIPTS, 1);
        $this->assertDatabaseCount('portal_cases', 2);
        $this->assertNoOperationalEffects();
    }

    public function test_failure_to_complete_the_receipt_rolls_back_the_case_message_and_audit(): void
    {
        $client = $this->client();
        $headers = $this->headers($this->actor($client));
        $key = (string) Str::uuid();
        $write = $headers + ['Idempotency-Key' => $key];
        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'update "'.self::RECEIPTS.'"')) {
                throw new RuntimeException('fixture: falló el acuse después de crear el caso');
            }
        });

        $this->postJson(self::OPEN, $this->input($client), $write)->assertInternalServerError();
        $this->assertDatabaseCount(self::RECEIPTS, 0);
        $this->assertDatabaseCount('portal_cases', 0);
        $this->assertDatabaseCount('portal_case_messages', 0);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'mobile_portal_case_opened']);
        $this->getJson($this->operation($client, $key), $headers)->assertNotFound();
        $fail = false;
        $this->postJson(self::OPEN, $this->input($client), $write)->assertCreated();
        $this->assertDatabaseCount(self::RECEIPTS, 1);
        $this->assertDatabaseCount('portal_cases', 1);
        $this->assertDatabaseCount('portal_case_messages', 1);
        $this->assertNoOperationalEffects();
    }

    private function client(): Client
    {
        return Client::factory()->create(['active' => true, 'portal_self_service_pilot_enabled' => true]);
    }

    private function actor(Client $client, ?array $grants = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', Role::CLIENTE)->sole())->create([
            'client_id' => $client->id, 'active' => true, 'portal_permissions' => $grants, 'portal_notices_enabled' => true,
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

    private function input(Client $client): array
    {
        return ['clientId' => (string) $client->id, 'category' => 'question', 'subject' => 'Consulta sintética', 'body' => 'Texto privado de la consulta.'];
    }

    private function operation(Client $client, string $key): string
    {
        return self::API.'/portal/incident-case-opening-operations/'.$key.'?clientId='.$client->id;
    }

    private function assertNoOperationalEffects(): void
    {
        foreach (['notifications', 'notification_deliveries', 'jobs', 'inventory_movements', 'goods_receipts', 'stock_reservations'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertSame([], Storage::disk('local')->allFiles());
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }
}
