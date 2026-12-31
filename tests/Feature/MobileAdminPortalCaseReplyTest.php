<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\OperationalTaskScope;
use App\Models\PortalCase;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Notifications\PortalUpdate;
use App\Services\ClientPortal\PortalCaseOpening;
use App\Services\Mobile\MobileAdminPortalCaseReply;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

final class MobileAdminPortalCaseReplyTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1';

    private const RECEIPTS = 'mobile_admin_portal_case_reply_receipts';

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
            'mobile.variant' => 'grouped', 'mobile.admin_portal_cases_read' => true, 'mobile.admin_portal_case_reply' => true,
            'wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => true,
        ]);
    }

    public function test_records_one_staff_reply_and_internal_notice_then_recovers_the_original_outcome_after_web_changes(): void
    {
        [$owner, $case, $admin, $scope] = $this->fixture();
        $colleague = $this->actor(Role::ADMINISTRACION);
        $this->enable($colleague, $scope->client_id, $scope->warehouse_id);
        $case->update(['status' => 'in_progress', 'assigned_to' => $colleague->id]);
        $key = (string) Str::uuid();
        $operation = $this->path($case, '/reply-operations/'.$key);
        $headers = $this->headers($admin);
        $write = $headers + ['Idempotency-Key' => $key];
        $input = ['body' => 'Respuesta sintética desde el terminal.', 'status' => 'resolved', 'assignToMe' => true];

        $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonFragment([
            'key' => MobileAdminPortalCaseReply::CAPABILITY, 'clientIds' => [(string) $case->client_id],
        ]);
        $receipt = $this->postJson($this->path($case, '/reply'), $input, $write)->assertCreated()
            ->assertJsonMissingPath('body')->assertJsonMissingPath('messageId')->assertJsonMissingPath('actorId')->json();
        $case->refresh();
        $this->assertSame('resolved', $case->status);
        $this->assertSame($admin->id, $case->assigned_to);
        $message = $case->messages()->where('from_staff', true)->sole();
        $this->assertSame($input['body'], $message->body);
        $this->assertSame($admin->id, $message->author_id);
        $this->assertNull($message->attachment_path);
        $this->assertSame([
            'operationKey' => $key, 'clientId' => (string) $case->client_id, 'caseId' => $case->public_id,
            'state' => 'completed', 'caseState' => 'resolved', 'assignedToMe' => true,
            'recordedAt' => $message->created_at->utc()->toIso8601ZuluString(), 'correlationId' => $key,
        ], $receipt);
        $this->assertDatabaseHas(self::RECEIPTS, [
            'operation_key' => $key, 'client_id' => $case->client_id, 'actor_id' => $admin->id,
            'portal_case_id' => $case->id, 'portal_case_message_id' => $message->id,
        ]);
        $notification = $owner->notifications()->sole();
        $this->assertSame(PortalUpdate::class, $notification->type);
        $this->assertSame([
            'title' => 'Respuesta de Administración', 'body' => $case->subject,
            'url' => route('client-portal.cases.show', $case->public_id, false), 'type' => 'portal_update',
        ], $notification->data);
        $this->postJson($this->path($case, '/reply'), $input, $write)->assertCreated()->assertExactJson($receipt);
        $this->postJson($this->path($case, '/reply'), ['status' => 'open'] + $input, $write)
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($this->path($case, '/reply'), ['assignToMe' => false] + $input, $write)
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($this->path($case, '/reply'), ['body' => 'Otra respuesta'] + $input, $write)
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->getJson($operation, $this->headers($colleague))->assertNotFound();
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseCount(self::RECEIPTS, 1);
        $this->assertSame(2, $case->messages()->count());

        $this->actingAs($colleague)->post(route('portal-admin.cases.reply', $case->public_id), [
            'body' => 'Seguimiento Web del caso resuelto.', 'status' => 'open', 'assign' => true,
            'attachment' => UploadedFile::fake()->createWithContent('revision.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertRedirect(route('portal-admin.cases.show', $case->public_id));
        $case->refresh();
        $this->assertSame('open', $case->status);
        $this->assertSame($colleague->id, $case->assigned_to);
        $webReply = $case->messages()->where('author_id', $colleague->id)->sole();
        Storage::disk('local')->assertExists($webReply->attachment_path);
        $this->assertSame('revision.pdf', $webReply->attachment_name);

        $this->deleteJson(self::API.'/auth/sessions/current', [], $headers)->assertNoContent();
        $this->getJson($operation, $headers)->assertUnauthorized();
        $resumed = $this->headers($admin);
        $this->getJson($operation, $resumed)->assertOk()->assertExactJson($receipt);
        $this->postJson($this->path($case, '/reply'), $input, $resumed + ['Idempotency-Key' => $key])
            ->assertCreated()->assertExactJson($receipt);
        $this->assertSame('open', $case->refresh()->status);
        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseCount('portal_case_messages', 3);
        $this->assertDatabaseCount('mobile_portal_case_reply_receipts', 0);
        $this->assertNoOperationalEffects();
    }

    public function test_checks_live_role_client_and_case_for_writing_and_recovery(): void
    {
        [$owner, $case, $admin, $scope] = $this->fixture();
        $foreign = Client::factory()->create(['active' => true, 'portal_self_service_pilot_enabled' => true]);
        $alien = $this->open($this->actor(Role::CLIENTE, $foreign), 'Caso de otra empresa');
        $sameClient = $this->open($owner, 'Otro caso del cliente');
        $linked = $this->open($owner, 'Caso de devolución', (string) Str::uuid());
        $otherAdmin = $this->actor(Role::ADMINISTRACION);
        $warehouse = $this->actor(Role::ALMACEN);
        $delegate = $this->actor(Role::CLIENTE, $case->client, ['cases']);
        $this->enable($otherAdmin, $foreign->id, Warehouse::factory()->create(['client_id' => $foreign->id, 'active' => true])->id);
        $this->enable($warehouse, $scope->client_id, $scope->warehouse_id);
        $key = (string) Str::uuid();
        $headers = $this->headers($admin);
        $write = $headers + ['Idempotency-Key' => $key];
        $input = ['body' => 'Respuesta sintética autorizada.'];
        $operation = $this->path($case, '/reply-operations/'.$key);

        foreach ([$owner, $delegate, $warehouse] as $actor) {
            $control = $this->headers($actor);
            $this->postJson($this->path($case, '/reply'), $input, $control + ['Idempotency-Key' => $key])->assertForbidden();
            $this->getJson($operation, $control)->assertForbidden();
        }
        $this->getJson($operation)->assertUnauthorized();
        $this->getJson($operation, $this->headers($otherAdmin))->assertNotFound();
        $this->postJson($this->path($alien, '/reply'), $input, $write)->assertNotFound();
        $this->postJson($this->path($alien, '/reply', $case->client_id), $input, $write)->assertNotFound();
        $this->postJson($this->path($linked, '/reply'), $input, $write)->assertNotFound();
        $this->postJson($this->path($case, '/reply'), $input + ['assignToMe' => 'true'], $write)->assertUnprocessable();
        $this->postJson($this->path($case, '/reply'), $input + ['status' => 'closed'], $write)->assertUnprocessable();
        $this->postJson($this->path($case, '/reply'), $input + ['attachment' => 'adjunto'], $write)->assertUnprocessable();
        $this->postJson($this->path($case, '/reply').'&page=1', $input, $write)->assertUnprocessable();
        $this->postJson($this->path($case, '/reply'), $input, $headers + ['Idempotency-Key' => 'inválido'])
            ->assertUnprocessable()->assertJsonPath('code', 'invalid_idempotency_key');
        $this->assertDatabaseCount(self::RECEIPTS, 0);
        $this->assertDatabaseCount('notifications', 0);

        $case->update(['status' => 'resolved']);
        $this->postJson($this->path($case, '/reply'), $input, $write)->assertCreated()
            ->assertJsonPath('caseState', 'resolved')->assertJsonPath('assignedToMe', false);
        $this->postJson($this->path($sameClient, '/reply'), $input, $write)->assertConflict();
        $this->getJson($this->path($sameClient, '/reply-operations/'.$key), $headers)->assertNotFound();
        $scope->update(['enabled' => false]);
        $this->getJson($operation, $headers)->assertNotFound();
        $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonMissing(['key' => MobileAdminPortalCaseReply::CAPABILITY]);
        $scope->update(['enabled' => true]);
        $case->client->forceFill(['portal_self_service_pilot_enabled' => false])->save();
        $this->getJson($operation, $headers)->assertNotFound();
        $case->client->forceFill(['portal_self_service_pilot_enabled' => true])->save();
        config(['mobile.admin_portal_case_reply' => false]);
        $this->getJson($operation, $headers)->assertNotFound();
        $this->getJson(self::API.'/me', $headers)->assertOk()
            ->assertJsonFragment(['key' => 'administration.incident-cases.read'])
            ->assertJsonMissing(['key' => MobileAdminPortalCaseReply::CAPABILITY]);
        $this->assertDatabaseCount(self::RECEIPTS, 1);
        $this->assertDatabaseCount('portal_case_messages', 5);
        $this->assertDatabaseCount('notifications', 1);
        $this->assertNoOperationalEffects();
    }

    public function test_rolls_back_the_message_case_and_notice_together_and_respects_the_openers_notification_choice(): void
    {
        [$owner, $case, $admin] = $this->fixture();
        $key = (string) Str::uuid();
        $headers = $this->headers($admin);
        $write = $headers + ['Idempotency-Key' => $key];
        $input = ['body' => 'Respuesta de prueba transaccional.', 'status' => 'in_progress', 'assignToMe' => true];
        $before = $case->only(['status', 'assigned_to', 'updated_at']);
        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'update "'.self::RECEIPTS.'"')) {
                throw new RuntimeException('fixture: falló el acuse después del aviso interno');
            }
        });

        $this->travel(2)->seconds();
        $this->postJson($this->path($case, '/reply'), $input, $write)->assertInternalServerError();
        $this->assertEquals($before, $case->refresh()->only(array_keys($before)));
        $this->assertDatabaseCount('portal_case_messages', 1);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount(self::RECEIPTS, 0);
        $this->getJson($this->path($case, '/reply-operations/'.$key), $headers)->assertNotFound();

        $owner->forceFill(['portal_notices_enabled' => false])->save();
        $fail = false;
        $this->postJson($this->path($case, '/reply'), $input, $write)->assertCreated()->assertJsonPath('caseState', 'in_progress');
        $this->assertDatabaseCount('portal_case_messages', 2);
        $this->assertDatabaseCount(self::RECEIPTS, 1);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertNoOperationalEffects();
    }

    /** @return array{User, PortalCase, User, OperationalTaskScope} */
    private function fixture(): array
    {
        $client = Client::factory()->create(['active' => true, 'portal_self_service_pilot_enabled' => true]);
        $owner = $this->actor(Role::CLIENTE, $client);
        $admin = $this->actor(Role::ADMINISTRACION);
        $warehouse = Warehouse::factory()->create(['client_id' => $client->id, 'active' => true]);

        return [$owner, $this->open($owner, 'Consulta sintética de servicio'), $admin, $this->enable($admin, $client->id, $warehouse->id)];
    }

    private function actor(string $role, ?Client $client = null, ?array $grants = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
            'client_id' => $client?->id, 'active' => true, 'portal_permissions' => $grants, 'portal_notices_enabled' => true,
        ]);
    }

    private function enable(User $actor, int $clientId, int $warehouseId): OperationalTaskScope
    {
        return OperationalTaskScope::query()->create([
            'user_id' => $actor->id, 'client_id' => $clientId, 'warehouse_id' => $warehouseId, 'enabled' => true,
        ]);
    }

    private function open(User $owner, string $subject, ?string $returnId = null): PortalCase
    {
        return app(PortalCaseOpening::class)->open($owner, $subject, 'question', 'Solicitud inicial.', returnPublicId: $returnId);
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }

    private function path(PortalCase $case, string $suffix, ?int $clientId = null): string
    {
        return self::API.'/administration/incident-cases/'.$case->public_id.$suffix.'?clientId='.($clientId ?? $case->client_id);
    }

    private function assertNoOperationalEffects(): void
    {
        foreach (['inventory_movements', 'goods_receipts', 'stock_reservations', 'notification_deliveries', 'jobs'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }
}
