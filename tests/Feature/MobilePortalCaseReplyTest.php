<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\PortalCase;
use App\Models\Role;
use App\Models\User;
use App\Notifications\PortalUpdate;
use App\Services\ClientPortal\PortalCaseOpening;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

final class MobilePortalCaseReplyTest extends TestCase
{
    private const API = '/api/mobile/v1';

    protected function setUp(): void
    {
        parent::setUp();
        if (! $this->app->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))
            || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('Este ensayo exige SQLite en memoria con APP_ENV=testing.');
        }
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertSuccessful();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config([
            'mobile.variant' => 'grouped', 'mobile.portal_cases_read' => true, 'mobile.portal_case_reply' => true,
            'wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => false,
        ]);
        Storage::fake('local');
        Queue::fake();
        Notification::fake();
    }

    public function test_case_reply_is_actor_idempotent_and_preserves_ticket_state_access_and_privacy(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $owner = $this->actor($client);
        $delegate = $this->actor($client, ['cases']);
        $insufficient = $this->actor($client, ['reports']);
        $foreign = $this->actor(Client::factory()->create(['active' => true]));
        $case = $this->case($owner);
        $case->update(['status' => 'in_progress']);
        $other = $this->case($owner);
        $outside = $this->case($foreign);
        $linked = $this->case($owner, (string) Str::uuid());
        $ticketState = $case->only(['status', 'assigned_to', 'opened_by', 'client_id']);
        $ownerHeaders = $this->headers($owner);
        $delegateHeaders = $this->headers($delegate);
        $outsideHeaders = $this->headers($foreign);
        $insufficientHeaders = $this->headers($insufficient);
        $route = $this->path($case);
        $key = (string) Str::uuid();
        $operation = $route.'/reply-operations/'.$key;
        $write = $delegateHeaders + ['Idempotency-Key' => $key];
        $input = ['body' => 'Confirmamos la información del caso general.'];
        foreach ([$ownerHeaders, $delegateHeaders] as $headers) {
            $this->getJson(self::API.'/me', $headers)->assertOk()
                ->assertJsonFragment(['key' => 'portal.incident-cases.reply', 'clientIds' => [(string) $client->id]]);
        }
        $this->getJson(self::API.'/me', $insufficientHeaders)->assertOk()->assertJsonMissing(['key' => 'portal.incident-cases.reply']);
        $this->getJson($operation, $delegateHeaders)->assertNotFound();
        $this->postJson($route.'/reply', $input, $insufficientHeaders + ['Idempotency-Key' => $key])->assertForbidden();
        $this->postJson($route.'/reply', $input, $outsideHeaders + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($this->path($outside).'/reply', $input, $write)->assertNotFound();
        $this->postJson($this->path($linked).'/reply', $input, $ownerHeaders + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($route.'/reply', $input + ['attachment' => 'inventado'], $write)->assertUnprocessable();
        $this->postJson($route.'/reply', $input + ['status' => 'resolved'], $write)->assertUnprocessable();
        $this->postJson($route.'/reply', ['body' => str_repeat('a', 6001)], $write)->assertUnprocessable();
        $this->postJson($route.'/reply', ['body' => str_repeat('a', 8192)], $write)->assertStatus(413);
        $this->postJson($route.'/reply', ['body' => '   '], $write)->assertUnprocessable();
        $this->assertDatabaseCount('mobile_portal_case_reply_receipts', 0);

        $previousUpdate = $case->updated_at;
        $this->travel(2)->seconds();
        $receipt = $this->postJson($route.'/reply', $input, $write)->assertCreated()
            ->assertJsonPath('operationKey', $key)->assertJsonPath('caseId', $case->public_id)
            ->assertJsonPath('state', 'completed')->assertJsonPath('correlationId', $key)
            ->assertJsonMissingPath('body')->assertJsonMissingPath('messageId')->assertJsonMissingPath('actorId')
            ->assertJsonMissingPath('attachmentPath')->json();
        $case->refresh();
        $this->assertEquals($ticketState, $case->only(array_keys($ticketState)));
        $this->assertTrue($case->updated_at->gt($previousUpdate));
        $message = $case->messages()->where('author_id', $delegate->id)->sole();
        $this->assertSame($input['body'], $message->body);
        $this->assertFalse($message->from_staff);
        $this->assertNull($message->attachment_path);
        $this->assertDatabaseHas('mobile_portal_case_reply_receipts', [
            'operation_key' => $key, 'actor_id' => $delegate->id, 'client_id' => $client->id,
            'portal_case_id' => $case->id, 'portal_case_message_id' => $message->id,
        ]);
        $this->getJson($route, $ownerHeaders)->assertOk()->assertJsonPath('items.1.body', $input['body'])
            ->assertJsonPath('items.1.origin', 'client')->assertJsonPath('items.1.hasAttachment', false);
        $this->postJson($route.'/reply', $input, $write)->assertCreated()->assertExactJson($receipt);
        $this->postJson($route.'/reply', ['body' => 'Texto distinto'], $write)
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($this->path($other).'/reply', $input, $write)->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($route.'/reply', $input, $ownerHeaders + ['Idempotency-Key' => $key])->assertNotFound();
        $this->getJson($operation, $ownerHeaders)->assertNotFound();
        $this->getJson($operation, $outsideHeaders)->assertNotFound();
        $this->getJson($this->path($other).'/reply-operations/'.$key, $delegateHeaders)->assertNotFound();
        $this->deleteJson(self::API.'/auth/sessions/current', [], $delegateHeaders)->assertNoContent();
        $this->getJson($operation, $delegateHeaders)->assertUnauthorized();
        $resumed = $this->headers($delegate);
        $this->getJson($operation, $resumed)->assertOk()->assertExactJson($receipt);
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('inventory_movements', 0);

        $admin = User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->sole())->create();
        $this->actingAs($admin)->post(route('portal-admin.cases.reply', $case->public_id), [
            'body' => 'Resolución del equipo de Atención.', 'status' => 'resolved', 'assign' => true,
        ])->assertRedirect(route('portal-admin.cases.show', $case->public_id));
        Notification::assertSentTo($owner, PortalUpdate::class);
        $this->assertSame('resolved', $case->refresh()->status);
        $this->assertSame($admin->id, $case->assigned_to);
        $this->getJson($operation, $resumed)->assertOk()->assertExactJson($receipt);
        $this->postJson($route.'/reply', $input, $resumed + ['Idempotency-Key' => $key])->assertCreated()->assertExactJson($receipt);
        $this->postJson($route.'/reply', $input, $resumed + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->assertDatabaseCount('mobile_portal_case_reply_receipts', 1);
        $this->assertSame(3, $case->messages()->count());
        $this->assertSame(1, $case->messages()->where('author_id', $delegate->id)->count());
        $delegate->forceFill(['portal_permissions' => ['reports']])->save();
        $this->getJson($operation, $resumed)->assertForbidden();
        $this->getJson(self::API.'/me', $resumed)->assertOk()->assertJsonMissing(['key' => 'portal.incident-cases.reply']);
    }

    public function test_client_web_attachments_still_work_and_failed_mobile_reply_rolls_back_message_and_receipt(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $owner = $this->actor($client);
        $case = $this->case($owner);
        $this->actingAs($owner)->post(route('client-portal.cases.reply', $case->public_id), [
            'body' => 'Mensaje Web con su adjunto.',
            'attachment' => UploadedFile::fake()->createWithContent('nota.pdf', "%PDF-1.4\n% Ficticio\n%%EOF"),
        ])->assertRedirect(route('client-portal.cases.show', $case->public_id));
        $web = $case->messages()->where('body', 'Mensaje Web con su adjunto.')->sole();
        $this->assertFalse($web->from_staff);
        $this->assertSame('nota.pdf', $web->attachment_name);
        Storage::disk('local')->assertExists($web->attachment_path);
        $status = $case->refresh()->only(['status', 'assigned_to', 'updated_at']);
        $headers = $this->headers($owner);
        $key = (string) Str::uuid();
        $write = $headers + ['Idempotency-Key' => $key];
        $route = $this->path($case);
        $input = ['body' => 'Mensaje móvil de reintento.'];
        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'update "mobile_portal_case_reply_receipts"')) {
                throw new RuntimeException('fixture: falló la persistencia del comprobante');
            }
        });
        $this->travel(2)->seconds();
        $this->postJson($route.'/reply', $input, $write)->assertInternalServerError();
        $this->assertSame(2, $case->messages()->count());
        $this->assertEquals($status, $case->refresh()->only(array_keys($status)));
        $this->assertDatabaseCount('mobile_portal_case_reply_receipts', 0);
        $this->getJson($route.'/reply-operations/'.$key, $headers)->assertNotFound();
        $fail = false;
        $this->postJson($route.'/reply', $input, $write)->assertCreated();
        $this->assertSame(3, $case->messages()->count());
        $this->assertDatabaseCount('mobile_portal_case_reply_receipts', 1);
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
        $this->assertSame([$web->attachment_path], Storage::disk('local')->allFiles());

        config(['wms.client_portal_self_service_pilot_only' => true]);
        $this->getJson($route.'/reply-operations/'.$key, $headers)->assertNotFound();
        $client->forceFill(['portal_self_service_pilot_enabled' => true])->save();
        $this->getJson($route.'/reply-operations/'.$key, $headers)->assertOk();
        config(['mobile.portal_case_reply' => false]);
        $this->getJson($route.'/reply-operations/'.$key, $headers)->assertNotFound();
    }

    private function actor(Client $client, ?array $grants = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', Role::CLIENTE)->sole())->create([
            'client_id' => $client->id, 'active' => true, 'portal_permissions' => $grants, 'portal_notices_enabled' => true,
        ]);
    }

    private function case(User $owner, ?string $returnId = null): PortalCase
    {
        return app(PortalCaseOpening::class)->open($owner, 'Caso general sintético', 'service', 'Mensaje original.', returnPublicId: $returnId);
    }

    private function path(PortalCase $case): string
    {
        return self::API.'/portal/incident-cases/'.$case->public_id;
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
