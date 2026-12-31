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
use Illuminate\Support\Str;
use Tests\TestCase;

final class MobileAdminPortalCaseReadingTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1';

    private const CASES = self::API.'/administration/incident-cases';

    private const CAPABILITY = 'administration.incident-cases.read';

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
            'mobile.variant' => 'grouped',
            'mobile.admin_portal_cases_read' => true,
            'wms.client_portal_self_service_enabled' => true,
            'wms.client_portal_self_service_pilot_only' => false,
        ]);
    }

    public function test_lists_general_cases_and_text_by_explicit_client_without_writing(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $other = Client::factory()->create(['active' => true]);
        $actor = $this->actor(Role::ADMINISTRACION);
        $owner = $this->actor(Role::CLIENTE, $client);
        $otherOwner = $this->actor(Role::CLIENTE, $other);
        $warehouse = Warehouse::factory()->create(['client_id' => $client->id, 'active' => true]);
        $this->pair($actor, $client, $warehouse);
        $this->pair($actor, $client, Warehouse::factory()->create(['client_id' => null, 'active' => true]));
        $this->pair($actor, $other, $warehouse);
        $older = $this->open($owner, 'Caso anterior');
        $primary = $this->open($owner, 'Caso principal');
        $primary->update(['status' => 'in_progress', 'assigned_to' => $actor->id]);
        $internal = $primary->messages()->create([
            'author_id' => $actor->id, 'from_staff' => true, 'body' => "Respuesta de Atención.\nSegunda línea.",
            'attachment_path' => 'portal-private/attachments/ficticio.pdf', 'attachment_name' => 'adjunto-sintetico.pdf',
        ]);
        $primary->messages()->create(['author_id' => $owner->id, 'from_staff' => false, 'body' => 'Seguimiento del cliente.']);
        $linked = $this->open($owner, 'Caso de devolución', (string) Str::uuid());
        $foreign = $this->open($otherOwner, 'Caso de otra empresa');
        DB::table('portal_cases')->whereIn('id', [$older->id, $primary->id])->update(['updated_at' => '2026-12-30 12:00:00']);
        $headers = $this->headers($actor);
        $snapshot = $this->snapshot();

        $this->getJson(self::API.'/me', $headers)->assertOk()
            ->assertJsonFragment(['key' => self::CAPABILITY, 'clientIds' => [(string) $client->id]])
            ->assertJsonMissing(['key' => 'portal.incident-cases.attachments.read']);
        $query = '?clientId='.$client->id;
        $summary = [
            'id' => $primary->public_id, 'subject' => $primary->subject, 'category' => 'question', 'state' => 'in_progress',
            'createdAt' => $primary->created_at->utc()->toIso8601ZuluString(),
            'updatedAt' => $primary->fresh()->updated_at->utc()->toIso8601ZuluString(),
        ];
        $this->getJson(self::CASES.$query.'&limit=1', $headers)->assertOk()->assertExactJson([
            'clientId' => (string) $client->id, 'items' => [$summary], 'page' => 1, 'nextPage' => 2,
        ]);
        $this->getJson(self::CASES.$query.'&limit=1&page=2', $headers)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $older->public_id)->assertJsonPath('page', 2)->assertJsonPath('nextPage', null);

        $initial = $primary->messages()->oldest('id')->firstOrFail();
        $thread = self::CASES.'/'.$primary->public_id.$query;
        $this->getJson($thread.'&limit=2', $headers)->assertOk()->assertExactJson([
            'clientId' => (string) $client->id, 'case' => $summary, 'page' => 1, 'nextPage' => 2,
            'items' => [
                ['body' => $initial->body, 'createdAt' => $initial->created_at->utc()->toIso8601ZuluString(), 'origin' => 'client'],
                ['body' => $internal->body, 'createdAt' => $internal->created_at->utc()->toIso8601ZuluString(), 'origin' => 'staff'],
            ],
        ]);
        $this->getJson($thread.'&limit=2&page=2', $headers)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.body', 'Seguimiento del cliente.')->assertJsonPath('nextPage', null);
        $this->getJson(self::CASES.'/'.$linked->public_id.$query, $headers)->assertNotFound();
        $this->getJson(self::CASES.'/'.$foreign->public_id.$query, $headers)->assertNotFound();
        $this->getJson(self::CASES.'?clientId='.$other->id, $headers)->assertNotFound();
        $this->getJson(self::CASES.'/'.$primary->public_id.'/attachments/'.$internal->id.'/content'.$query, $headers)->assertNotFound();

        $this->assertSame($snapshot, $this->snapshot());
        Notification::assertNothingSent();
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_rechecks_operational_pairs_and_web_pilot_for_the_same_session(): void
    {
        $client = Client::factory()->create(['active' => true, 'portal_self_service_pilot_enabled' => true]);
        $other = Client::factory()->create(['active' => true, 'portal_self_service_pilot_enabled' => false]);
        $actor = $this->actor(Role::ADMINISTRACION);
        $primary = $this->open($this->actor(Role::CLIENTE, $client), 'Caso de la primera empresa');
        $second = $this->open($this->actor(Role::CLIENTE, $other), 'Caso de la segunda empresa');
        $warehouse = Warehouse::factory()->create(['client_id' => null, 'active' => true]);
        $pair = $this->pair($actor, $client, $warehouse);
        $alternate = Warehouse::factory()->create(['client_id' => $client->id, 'active' => true]);
        $backupPair = $this->pair($actor, $client, $alternate);
        $this->pair($actor, $other, $warehouse);
        $headers = $this->headers($actor);

        $this->getJson(self::API.'/me', $headers)->assertOk()
            ->assertJsonFragment(['key' => self::CAPABILITY, 'clientIds' => [(string) $client->id, (string) $other->id]]);
        $detail = self::CASES.'/'.$primary->public_id.'?clientId='.$client->id;
        $otherDetail = self::CASES.'/'.$second->public_id.'?clientId='.$other->id;
        $this->getJson($detail, $headers)->assertOk();
        $this->getJson($otherDetail, $headers)->assertOk();
        $this->getJson(self::CASES.'/'.$second->public_id.'?clientId='.$client->id, $headers)->assertNotFound();

        config(['wms.client_portal_self_service_pilot_only' => true]);
        $this->getJson(self::API.'/me', $headers)->assertOk()
            ->assertJsonFragment(['key' => self::CAPABILITY, 'clientIds' => [(string) $client->id]]);
        $this->getJson($otherDetail, $headers)->assertNotFound();

        $pair->update(['enabled' => false]);
        $this->getJson($detail, $headers)->assertOk();
        $alternate->update(['active' => false]);
        $this->getJson($detail, $headers)->assertNotFound();
        $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
        $alternate->update(['active' => true]);
        $this->getJson($detail, $headers)->assertOk();
        $backupPair->update(['enabled' => false]);
        $this->getJson($detail, $headers)->assertNotFound();

        config(['wms.client_portal_self_service_pilot_only' => false]);
        $this->getJson($otherDetail, $headers)->assertOk();
        $other->update(['active' => false]);
        $this->getJson($otherDetail, $headers)->assertNotFound();
        $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
        $this->deleteJson(self::API.'/auth/sessions/current', [], $headers)->assertNoContent();
        $this->getJson($detail, $headers)->assertUnauthorized();
    }

    public function test_enforces_exact_admin_role_fixed_web_client_and_closed_flags(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $other = Client::factory()->create(['active' => true]);
        $actor = $this->actor(Role::ADMINISTRACION, $client);
        $owner = $this->actor(Role::CLIENTE, $client);
        $case = $this->open($owner, 'Caso general propio');
        $foreign = $this->open($this->actor(Role::CLIENTE, $other), 'Caso ajeno');
        $warehouse = Warehouse::factory()->create(['client_id' => null, 'active' => true]);
        $this->pair($actor, $client, $warehouse);
        $this->pair($actor, $other, $warehouse);
        $staffHeaders = $this->headers($actor);
        $url = self::CASES.'?clientId='.$client->id;
        $detail = self::CASES.'/'.$case->public_id.'?clientId='.$client->id;
        $this->getJson($url, $staffHeaders)->assertOk();
        $this->getJson(self::API.'/me', $staffHeaders)->assertOk()
            ->assertJsonFragment(['key' => self::CAPABILITY, 'clientIds' => [(string) $client->id]]);
        $this->getJson(self::CASES.'/'.$foreign->public_id.'?clientId='.$other->id, $staffHeaders)->assertNotFound();

        foreach ([$owner, $this->actor(Role::CLIENTE, $client, ['cases']), $this->actor(Role::ALMACEN), $this->actor(Role::SUPERADMIN)] as $control) {
            $this->pair($control, $client, $warehouse);
            $headers = $this->headers($control);
            $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
            $this->getJson($url, $headers)->assertForbidden();
            $this->getJson($detail, $headers)->assertForbidden();
        }
        $this->getJson($url, $this->headers($this->actor(Role::ADMINISTRACION)))->assertNotFound();
        $this->getJson($detail)->assertUnauthorized();

        foreach ([
            ['mobile.admin_portal_cases_read' => false], ['mobile.variant' => 'legacy'], ['wms.client_portal_self_service_enabled' => false],
        ] as $disabled) {
            foreach ($disabled as $key => $value) {
                $old = config($key);
                config([$key => $value]);
                $this->getJson($url, $staffHeaders)->assertNotFound();
                $this->getJson($detail, $staffHeaders)->assertNotFound();
                $this->getJson(self::API.'/me', $staffHeaders)->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
                config([$key => $old]);
            }
        }
        $this->getJson($detail, $staffHeaders)->assertOk();
    }

    public function test_requires_canonical_client_and_bounded_pagination_without_warehouse_query(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $actor = $this->actor(Role::ADMINISTRACION);
        $this->pair($actor, $client, Warehouse::factory()->create(['client_id' => $client->id, 'active' => true]));
        $headers = $this->headers($actor);
        $detail = self::CASES.'/'.Str::uuid();

        foreach (['', '?clientId=0', '?clientId=01', '?clientId[]=1', '?clientId='.$client->id.'&warehouseId=1',
            '?clientId='.$client->id.'&page=0', '?clientId='.$client->id.'&page=1001',
            '?clientId='.$client->id.'&limit=51', '?clientId='.$client->id.'&limit[]=1'] as $query) {
            $this->getJson(self::CASES.$query, $headers)->assertUnprocessable();
            $this->getJson($detail.$query, $headers)->assertUnprocessable();
        }
        $this->getJson(self::CASES.'?clientId='.$client->id.'&page=1000&limit=1', $headers)->assertOk()->assertExactJson([
            'clientId' => (string) $client->id, 'items' => [], 'page' => 1000, 'nextPage' => null,
        ]);
        $this->getJson($detail.'?clientId='.$client->id, $headers)->assertNotFound();
    }

    private function actor(string $role, ?Client $client = null, ?array $grants = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
            'client_id' => $client?->id, 'active' => true, 'portal_permissions' => $grants,
        ]);
    }

    private function pair(User $actor, Client $client, Warehouse $warehouse): OperationalTaskScope
    {
        return OperationalTaskScope::query()->create([
            'user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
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

    private function open(User $owner, string $subject, ?string $returnId = null): PortalCase
    {
        return app(PortalCaseOpening::class)->open($owner, $subject, 'question', 'Mensaje inicial.', returnPublicId: $returnId);
    }

    private function snapshot(): array
    {
        return array_map(static fn (string $table): array => DB::table($table)->orderBy('id')->get()->map(static fn (object $row): array => (array) $row)->all(), [
            'portal_cases', 'portal_case_messages', 'audit_logs', 'notifications', 'notification_deliveries', 'jobs',
            'goods_receipts', 'inventory_movements', 'stock_reservations',
        ]);
    }
}
