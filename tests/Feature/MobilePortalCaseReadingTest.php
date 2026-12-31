<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\PortalCase;
use App\Models\Role;
use App\Models\User;
use App\Services\ClientPortal\PortalCaseOpening;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\MobileReturnEvidenceFixture;
use Tests\TestCase;

final class MobilePortalCaseReadingTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1';

    private const CASES = self::API.'/portal/incident-cases';

    private const CAPABILITY = 'portal.incident-cases.read';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        Mail::fake();
        Notification::fake();
        Queue::fake();
        Http::preventStrayRequests();
        config([
            'mobile.portal_cases_read' => true,
            'mobile.portal_incident_cases' => false,
            'wms.client_portal_self_service_enabled' => true,
            'wms.client_portal_self_service_pilot_only' => false,
        ]);
    }

    public function test_returns_only_general_cases_for_the_same_client_and_only_authorized_message_fields(): void
    {
        $aurora = Client::factory()->create(['active' => true]);
        $brisa = Client::factory()->create(['active' => true]);
        $owner = $this->actor($aurora);
        $delegate = $this->actor($aurora, ['cases']);
        $denied = $this->actor($aurora, ['returns']);
        $anotherOwner = $this->actor($brisa);
        $staff = $this->actor($aurora, role: Role::ADMINISTRACION);
        $case = $this->open($delegate, 'Consulta sintética de recepción', 'Consulta del cliente.');
        $case->update(['status' => 'in_progress', 'assigned_to' => $staff->id]);
        $message = $case->messages()->create([
            'author_id' => $staff->id, 'from_staff' => true, 'body' => "Respuesta de Atención.\nSegunda línea.",
            'attachment_path' => 'portal-private/attachments/ficticio.pdf', 'attachment_name' => 'nombre-interno.pdf',
        ]);
        $partialAttachment = $case->messages()->create([
            'author_id' => $delegate->id, 'from_staff' => false, 'body' => 'Seguimiento del cliente.',
            'attachment_path' => null, 'attachment_name' => 'metadata-sin-fichero.pdf',
        ]);
        $linked = $this->open($owner, 'Caso vinculado de Aurora', 'Texto de devolución.', (string) Str::uuid());
        $outside = $this->open($anotherOwner, 'Conversación de Brisa', 'Texto de otra empresa.');
        $ownerHeaders = $this->headers($owner);
        $delegateHeaders = $this->headers($delegate);
        $staffHeaders = $this->headers($staff);
        $deniedHeaders = $this->headers($denied);
        $outsideHeaders = $this->headers($anotherOwner);
        $snapshot = $this->snapshot();

        $summary = [
            'id' => $case->public_id, 'subject' => 'Consulta sintética de recepción', 'category' => 'question', 'state' => 'in_progress',
            'createdAt' => $case->fresh()->created_at->utc()->toIso8601ZuluString(),
            'updatedAt' => $case->fresh()->updated_at->utc()->toIso8601ZuluString(),
        ];
        foreach ([$ownerHeaders, $delegateHeaders] as $headers) {
            $this->getJson(self::API.'/me', $headers)->assertOk()
                ->assertJsonFragment(['key' => self::CAPABILITY, 'clientIds' => [(string) $aurora->id]])
                ->assertJsonMissing(['key' => 'portal.incident-cases.create']);
            $this->getJson(self::CASES.'?clientId='.$brisa->id, $headers)->assertOk()
                ->assertExactJson(['items' => [$summary], 'page' => 1, 'nextPage' => null]);
            $firstMessage = $case->messages()->oldest('id')->firstOrFail();
            $this->getJson(self::CASES.'/'.$case->public_id, $headers)->assertOk()
                ->assertExactJson([
                    'case' => $summary,
                    'items' => [
                        ['body' => $firstMessage->body, 'createdAt' => $firstMessage->created_at->utc()->toIso8601ZuluString(), 'origin' => 'client', 'hasAttachment' => false],
                        ['body' => $message->body, 'createdAt' => $message->created_at->utc()->toIso8601ZuluString(), 'origin' => 'staff', 'hasAttachment' => true],
                        ['body' => $partialAttachment->body, 'createdAt' => $partialAttachment->created_at->utc()->toIso8601ZuluString(), 'origin' => 'client', 'hasAttachment' => false],
                    ],
                    'page' => 1, 'nextPage' => null,
                ]);
            $this->getJson(self::CASES.'/'.$linked->public_id, $headers)->assertNotFound();
            $this->getJson(self::CASES.'/'.$outside->public_id, $headers)->assertNotFound();
        }

        foreach ([$staffHeaders, $deniedHeaders] as $headers) {
            $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
            $this->getJson(self::CASES, $headers)->assertForbidden();
            $this->getJson(self::CASES.'/'.$case->public_id, $headers)->assertForbidden();
        }
        $this->getJson(self::CASES, $outsideHeaders)->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $outside->public_id);
        $this->getJson(self::CASES.'/'.$case->public_id, $outsideHeaders)->assertNotFound();
        $this->getJson(self::CASES.'/'.$case->public_id)->assertUnauthorized();
        $this->assertSame($snapshot, $this->snapshot());
        Notification::assertNothingSent();
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_rechecks_the_mobile_switch_web_pilot_and_delegate_grant_with_an_existing_session(): void
    {
        $client = Client::factory()->create(['active' => true, 'portal_self_service_pilot_enabled' => false]);
        $delegate = $this->actor($client, ['cases']);
        $headers = $this->headers($delegate);
        $case = $this->open($delegate, 'Consulta en piloto', 'Mensaje inicial.');
        $detail = self::CASES.'/'.$case->public_id;

        config(['mobile.portal_cases_read' => false, 'mobile.portal_incident_cases' => true]);
        $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
        $this->getJson(self::CASES, $headers)->assertNotFound();
        $this->getJson($detail, $headers)->assertNotFound();
        config(['mobile.portal_cases_read' => true, 'wms.client_portal_self_service_enabled' => false]);
        $this->getJson(self::CASES, $headers)->assertNotFound();
        config(['wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => true]);
        $this->getJson($detail, $headers)->assertNotFound();
        $client->forceFill(['portal_self_service_pilot_enabled' => true])->save();
        $this->getJson(self::API.'/me', $headers)->assertOk()
            ->assertJsonFragment(['key' => self::CAPABILITY, 'clientIds' => [(string) $client->id]]);
        $this->getJson($detail, $headers)->assertOk();
        $this->getJson(self::CASES, $headers)->assertOk()->assertJsonPath('items.0.id', $case->public_id);
        $delegate->update(['portal_permissions' => ['reports']]);
        $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
        $this->getJson($detail, $headers)->assertForbidden();
        $this->getJson(self::CASES, $headers)->assertForbidden();
        $delegate->update(['portal_permissions' => ['cases']]);
        $this->deleteJson(self::API.'/auth/sessions/current', [], $headers)->assertNoContent();
        $this->getJson($detail, $headers)->assertUnauthorized();
    }

    public function test_lists_by_update_and_paginates_messages_in_web_thread_order(): void
    {
        $owner = $this->actor(Client::factory()->create(['active' => true]));
        $headers = $this->headers($owner);
        $older = $this->open($owner, 'Caso anterior', 'Mensaje anterior.');
        $middle = $this->open($owner, 'Caso con empate', 'Mensaje intermedio.');
        $latest = $this->open($owner, 'Caso más reciente', 'Primer mensaje.');
        $latest->messages()->create(['author_id' => $owner->id, 'from_staff' => false, 'body' => 'Segundo mensaje.']);
        $latest->messages()->create(['author_id' => $owner->id, 'from_staff' => false, 'body' => 'Tercer mensaje.']);
        DB::table('portal_cases')->where('id', $older->id)->update(['updated_at' => '2026-12-30 11:00:00']);
        DB::table('portal_cases')->whereIn('id', [$middle->id, $latest->id])->update(['updated_at' => '2026-12-30 12:00:00']);
        $detail = self::CASES.'/'.$latest->public_id;

        $this->getJson(self::CASES.'?limit=2', $headers)->assertOk()->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.id', $latest->public_id)->assertJsonPath('items.1.id', $middle->public_id)
            ->assertJsonPath('page', 1)->assertJsonPath('nextPage', 2);
        $this->getJson(self::CASES.'?page=2&limit=2', $headers)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $older->public_id)->assertJsonPath('nextPage', null);
        $this->getJson($detail.'?limit=2', $headers)->assertOk()->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.body', 'Primer mensaje.')->assertJsonPath('items.1.body', 'Segundo mensaje.')
            ->assertJsonPath('page', 1)->assertJsonPath('nextPage', 2);
        $this->getJson($detail.'?page=2&limit=2', $headers)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.body', 'Tercer mensaje.')->assertJsonPath('page', 2)->assertJsonPath('nextPage', null);
        $this->getJson($detail.'?page=3&limit=2', $headers)->assertOk()->assertJsonCount(0, 'items')->assertJsonPath('nextPage', null);
        foreach (['?page=0', '?page=1001', '?limit=0', '?limit=51', '?limit[]=1'] as $query) {
            $this->getJson(self::CASES.$query, $headers)->assertUnprocessable();
            $this->getJson($detail.$query, $headers)->assertUnprocessable();
        }
    }

    public function test_downloads_private_attachment_bytes_only_for_the_case_and_client_in_scope(): void
    {
        Storage::fake('local');
        $client = Client::factory()->create(['active' => true]);
        $owner = $this->actor($client);
        $delegate = $this->actor($client, ['cases']);
        $foreign = $this->actor(Client::factory()->create(['active' => true]));
        $case = $this->open($owner, 'Caso con adjunto privado', 'Texto sintético.');
        $sibling = $this->open($owner, 'Otro caso del mismo cliente', 'Otro texto.');
        $linked = $this->open($owner, 'Caso de devolución', 'Texto vinculado.', (string) Str::uuid());
        $path = 'portal-private/attachments/ficticio.pdf';
        $pdf = MobileReturnEvidenceFixture::bytes();
        Storage::disk('local')->put($path, $pdf);

        $record = $case->messages()->oldest('id')->firstOrFail();
        $record->update(['attachment_path' => $path, 'attachment_name' => 'archivo-privado-original.pdf']);
        $link = $linked->messages()->oldest('id')->firstOrFail();
        $link->update(['attachment_path' => $path, 'attachment_name' => 'otro-archivo.pdf']);
        $base = self::CASES.'/'.$case->public_id.'/attachments';
        $url = $base.'/'.$record->id.'/content';
        $ownerHeaders = $this->headers($owner);
        $delegateHeaders = $this->headers($delegate);
        $foreignHeaders = $this->headers($foreign);
        $snapshot = $this->snapshot();

        $this->getJson($base, $ownerHeaders)->assertNotFound();
        config(['mobile.portal_case_attachments_read' => true]);
        foreach ([$ownerHeaders, $delegateHeaders] as $headers) {
            $this->getJson(self::API.'/me', $headers)->assertOk()
                ->assertJsonFragment(['key' => 'portal.incident-cases.attachments.read', 'clientIds' => [(string) $client->id]]);
            $this->getJson($base, $headers)->assertOk()->assertExactJson([
                'caseId' => $case->public_id,
                'items' => [[
                    'id' => (string) $record->id,
                    'createdAt' => $record->created_at->utc()->toIso8601ZuluString(),
                    'origin' => 'client',
                ]],
                'page' => 1,
                'nextPage' => null,
            ]);
            $response = $this->get($url, $headers)->assertOk()->assertContent($pdf)
                ->assertHeader('Content-Type', 'application/pdf')
                ->assertHeader('Content-Length', (string) strlen($pdf))
                ->assertHeader('Content-Disposition', 'attachment; filename="adjunto.pdf"')
                ->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertTrue($response->headers->hasCacheControlDirective('private'));
            $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        }
        $this->getJson($base, $foreignHeaders)->assertNotFound();
        $this->getJson($url, $foreignHeaders)->assertNotFound();
        $this->getJson($url)->assertUnauthorized();
        $this->getJson(self::CASES.'/'.$sibling->public_id.'/attachments/'.$record->id.'/content', $ownerHeaders)->assertNotFound();
        $this->getJson(self::CASES.'/'.$linked->public_id.'/attachments/'.$link->id.'/content', $ownerHeaders)->assertNotFound();
        $this->assertSame($snapshot, $this->snapshot());
        $this->assertSame($pdf, Storage::disk('local')->get($path));
        $delegate->update(['portal_permissions' => ['reports']]);
        $this->getJson($base, $delegateHeaders)->assertForbidden();
        $this->getJson($url, $delegateHeaders)->assertForbidden();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_rejects_missing_oversized_and_mislabeled_attachments(): void
    {
        Storage::fake('local');
        config(['mobile.portal_case_attachments_read' => true]);
        $actor = $this->actor(Client::factory()->create(['active' => true]));
        $case = $this->open($actor, 'Caso de comprobación del fichero', 'Texto sintético.');
        $headers = $this->headers($actor);
        $record = $case->messages()->firstOrFail();
        $path = 'portal-private/attachments/invalido.png';
        $record->update(['attachment_path' => $path, 'attachment_name' => 'subida.png']);
        $base = self::CASES.'/'.$case->public_id.'/attachments';
        $url = $base.'/'.$record->id.'/content';

        $this->getJson($base, $headers)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($url, $headers)->assertNotFound();
        Storage::disk('local')->put($path, MobileReturnEvidenceFixture::bytes());
        $this->getJson($url, $headers)->assertNotFound();
        Storage::disk('local')->put($path, str_repeat('s', (5 * 1024 * 1024) + 1));
        $this->getJson($base, $headers)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($url, $headers)->assertNotFound();
        $record->update(['attachment_path' => 'portal-private/attachments/../ajeno.pdf', 'attachment_name' => 'ajeno.pdf']);
        Storage::disk('local')->put('portal-private/ajeno.pdf', MobileReturnEvidenceFixture::bytes());
        $this->getJson($url, $headers)->assertNotFound();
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

    private function open(User $actor, string $subject, string $body, ?string $returnId = null): PortalCase
    {
        return app(PortalCaseOpening::class)->open($actor, $subject, 'question', $body, returnPublicId: $returnId);
    }

    private function snapshot(): array
    {
        return array_map(static fn (string $table): array => DB::table($table)->orderBy('id')->get()->map(static fn (object $row): array => (array) $row)->all(), [
            'portal_cases', 'portal_case_messages', 'audit_logs', 'notifications', 'notification_deliveries', 'jobs',
            'goods_receipts', 'inventory_movements', 'stock_reservations',
        ]);
    }
}
