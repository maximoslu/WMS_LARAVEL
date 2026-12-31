<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Notifications\PortalUpdate;
use App\Services\ClientPortal\PortalCaseOpening;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class MobilePortalCaseNoticesTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1';

    private const INBOX = self::API.'/portal/incident-case-notices';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        Mail::fake();
        Queue::fake();
        Http::preventStrayRequests();
        config([
            'mobile.portal_cases_read' => true,
            'mobile.portal_case_notices_read' => true,
            'wms.client_portal_self_service_enabled' => true,
            'wms.client_portal_self_service_pilot_only' => false,
        ]);
    }

    public function test_lists_and_marks_only_the_actors_current_case_notice(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 31)->setTime(12, 0));
        $client = Client::factory()->create(['active' => true]);
        $owner = $this->actor($client);
        $delegate = $this->actor($client, ['cases']);
        $foreign = $this->actor(Client::factory()->create(['active' => true]));
        $opening = app(PortalCaseOpening::class);
        $case = $opening->open($owner, 'Consulta sintética de recepción', 'question', 'Texto sintético.');
        $other = $opening->open($foreign, 'Consulta de otra empresa', 'question', 'Texto ajeno.');
        $linked = $opening->open($owner, 'Consulta vinculada a devolución', 'question', 'Texto vinculado.', returnPublicId: (string) Str::uuid());
        $path = static fn (string $id): string => route('client-portal.cases.show', ['case' => $id], false);
        $owner->notify(new PortalUpdate('Respuesta de Administración', 'Texto solo en Web.', $path($case->public_id)));
        $notice = $owner->notifications()->sole();
        $owner->notify(new PortalUpdate('Otra empresa', 'No visible.', $path($other->public_id)));
        $owner->notify(new PortalUpdate('Devolución', 'No visible.', $path($linked->public_id)));
        $owner->notify(new PortalUpdate('Otro recurso', 'No visible.', '/entregas/ficticia'));
        $owner->notify(new PortalUpdate('Ruta incorrecta', 'No visible.', 'https://example.invalid'.$path($case->public_id)));
        $delegate->notify(new PortalUpdate('Aviso de delegada', 'No accesible al titular.', $path($case->public_id)));
        $private = $delegate->notifications()->sole();
        $ownerHeaders = $this->headers($owner);
        $delegateHeaders = $this->headers($delegate);
        $foreignHeaders = $this->headers($foreign);
        $body = [
            'id' => $notice->id, 'caseId' => $case->public_id, 'subject' => $case->subject,
            'createdAt' => $notice->created_at->utc()->toIso8601ZuluString(), 'readAt' => null,
        ];

        $this->getJson(self::API.'/me', $ownerHeaders)->assertOk()
            ->assertJsonFragment(['key' => 'portal.incident-cases.notices.read', 'clientIds' => [(string) $client->id]]);
        $this->getJson(self::INBOX, $ownerHeaders)->assertOk()->assertExactJson(['items' => [$body], 'page' => 1, 'nextPage' => null]);
        $this->getJson(self::INBOX, $delegateHeaders)->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $private->id);
        $url = self::INBOX.'/'.$notice->id.'/read';
        $this->mark($url, $foreignHeaders)->assertNotFound();
        $this->mark($url, $delegateHeaders)->assertNotFound();
        foreach (['', '[]', '{', '{"unknown":"text"}'] as $invalid) {
            $this->mark($url, $ownerHeaders, $invalid)->assertUnprocessable();
            $this->assertNull($notice->fresh()->read_at);
        }
        $this->travel(2)->minutes();
        $body['readAt'] = now()->utc()->toIso8601ZuluString();
        $this->mark($url, $ownerHeaders)->assertOk()->assertExactJson($body);
        $this->travel(2)->minutes();
        $this->mark($url, $ownerHeaders, " \r\n{\n\t}\t ")->assertOk()->assertExactJson($body);
        $this->getJson(self::INBOX.'?unread=1', $ownerHeaders)->assertOk()->assertJsonCount(0, 'items');
        $this->assertNull($private->fresh()->read_at);

        $owner->update(['portal_permissions' => ['reports']]);
        $this->getJson(self::INBOX, $ownerHeaders)->assertForbidden();
        $this->mark($url, $ownerHeaders)->assertForbidden();
        $this->assertDatabaseCount('notifications', 6);
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_requires_case_reading_and_honors_the_portal_pilot(): void
    {
        $client = Client::factory()->create(['active' => true, 'portal_self_service_pilot_enabled' => false]);
        $owner = $this->actor($client);
        $headers = $this->headers($owner);
        config(['mobile.portal_case_notices_read' => false]);
        $this->getJson(self::INBOX, $headers)->assertNotFound();
        config(['mobile.portal_case_notices_read' => true, 'mobile.portal_cases_read' => false]);
        $this->getJson(self::INBOX, $headers)->assertNotFound();
        config(['mobile.portal_cases_read' => true, 'wms.client_portal_self_service_pilot_only' => true]);
        $this->getJson(self::INBOX, $headers)->assertNotFound();
        $client->forceFill(['portal_self_service_pilot_enabled' => true])->save();
        $this->getJson(self::INBOX, $headers)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson(self::INBOX, [])->assertUnauthorized();
    }

    private function mark(string $url, array $headers, string $body = '{}'): TestResponse
    {
        return $this->call('POST', $url, [], [], [],
            $this->transformHeadersToServerVars($headers + ['Content-Type' => 'application/json', 'Accept' => 'application/json']), $body);
    }

    private function actor(Client $client, ?array $grants = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', Role::CLIENTE)->sole())->create([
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
