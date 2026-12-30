<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\ReturnCase;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

final class MobilePortalReturnTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1';

    private const LIST = self::API.'/portal/returns';

    private const CAPABILITY = 'portal.returns.read';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        config(['wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => false]);
        Notification::fake();
    }

    public function test_returns_reuse_the_public_web_projection_and_paginate_only_the_accounts_client(): void
    {
        $owner = $this->customer();
        $other = $this->customer();
        $warehouse = Warehouse::factory()->create(['client_id' => null]);
        $first = $this->returned($owner->client_id, $warehouse, 'DEV-PRIMERA');
        $newest = $this->returned($owner->client_id, $warehouse, null, 'closed');
        $foreign = $this->returned($other->client_id, $warehouse, 'DEV-AJENA');
        $this->returned(null, $warehouse, 'DEV-SIN-CLIENTE');
        $first->lines()->create([
            'operation_key' => (string) Str::uuid(), 'creation_hash' => str_repeat('b', 64), 'state' => 'expected',
            'description' => 'Descripción interna', 'expected_units' => 46, 'evidence_path' => 'private/evidencia.pdf',
        ]);
        $first->events()->create([
            'operation_key' => (string) Str::uuid(), 'fingerprint' => str_repeat('c', 64),
            'action' => 'recorded', 'visibility' => 'internal', 'message' => 'Nota interna de inspección',
        ]);
        $auth = $this->headers($owner);
        $otherAuth = $this->headers($other);
        $cases = DB::table('return_cases')->orderBy('id')->get()->all();
        $events = DB::table('return_events')->orderBy('id')->get()->all();
        $this->getJson(self::API.'/me', $auth)->assertOk()
            ->assertJsonFragment(['key' => self::CAPABILITY, 'clientIds' => [(string) $owner->client_id]]);
        $this->getJson(self::LIST.'?page=1&limit=1&clientId='.$other->client_id, $auth)->assertOk()->assertExactJson([
            'page' => 1,
            'nextPage' => 2,
            'items' => [[
                'id' => $newest->public_id, 'reference' => 'DEV-'.str_pad((string) $newest->id, 6, '0', STR_PAD_LEFT),
                'state' => 'closed', 'stateLabel' => 'Resuelta', 'linesCount' => 0, 'createdAt' => '2026-12-30T06:00:00Z',
            ]],
        ]);
        $this->getJson(self::LIST.'?page=2&limit=1', $auth)->assertOk()->assertExactJson([
            'page' => 2,
            'nextPage' => null,
            'items' => [[
                'id' => $first->public_id, 'reference' => 'DEV-PRIMERA', 'state' => 'inspection',
                'stateLabel' => 'En inspección', 'linesCount' => 1, 'createdAt' => '2026-12-30T06:00:00Z',
            ]],
        ]);
        $this->getJson(self::LIST.'?page=3&limit=1', $auth)->assertOk()->assertExactJson([
            'page' => 3, 'nextPage' => null, 'items' => [],
        ]);
        $this->getJson(self::LIST.'?clientId='.$owner->client_id, $otherAuth)->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $foreign->public_id);
        $this->getJson(self::LIST.'?page=1001', $auth)->assertUnprocessable();
        $this->getJson(self::LIST.'?limit=51', $auth)->assertUnprocessable();
        $this->postJson(self::LIST, [], $auth)->assertMethodNotAllowed();
        $this->assertEquals($cases, DB::table('return_cases')->orderBy('id')->get()->all());
        $this->assertEquals($events, DB::table('return_events')->orderBy('id')->get()->all());
        $this->assertDatabaseCount('return_lines', 1);
        $this->assertDatabaseCount('inventory_movements', 0);
        Notification::assertNothingSent();
    }

    public function test_delegates_require_the_existing_returns_grant_and_cannot_keep_access_after_revocation(): void
    {
        $owner = $this->customer();
        $delegate = $this->customer($owner->client, ['returns']);
        $reports = $this->customer($owner->client, ['reports']);
        $direction = User::factory()->withRole(Role::query()->where('slug', Role::SUPERADMIN)->sole())->create();
        $warehouse = Warehouse::factory()->create(['client_id' => null]);
        $case = $this->returned($owner->client_id, $warehouse, 'DEV-DELEGADA');
        $headers = $this->headers($delegate);

        $this->getJson(self::API.'/me', $headers)->assertOk()
            ->assertJsonFragment(['key' => self::CAPABILITY, 'clientIds' => [(string) $owner->client_id]]);
        $this->getJson(self::LIST, $headers)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $case->public_id);
        foreach ([$reports, $direction] as $actor) {
            $ungranted = $this->headers($actor);
            $this->getJson(self::API.'/me', $ungranted)->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
            $this->getJson(self::LIST, $ungranted)->assertForbidden();
        }

        $delegate->update(['portal_permissions' => ['reports']]);
        $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
        $this->getJson(self::LIST, $headers)->assertForbidden();
    }

    public function test_detail_exposes_only_the_public_web_lines_and_communications(): void
    {
        $owner = $this->customer();
        $delegate = $this->customer($owner->client, ['returns']);
        $control = $this->customer($owner->client, ['reports']);
        $foreign = $this->customer();
        $warehouse = Warehouse::factory()->create(['client_id' => null]);
        $case = $this->returned($owner->client_id, $warehouse, 'DEV-COMPROBANTE');
        $case->lines()->create([
            'operation_key' => (string) Str::uuid(), 'creation_hash' => str_repeat('b', 64), 'state' => 'expected',
            'description' => 'Ref. interna', 'expected_units' => 46, 'evidence_path' => 'private/evidencia.pdf',
        ]);
        foreach (['client' => 'Información comunicada', 'internal' => 'Nota interna'] as $visibility => $message) {
            $case->events()->create([
                'operation_key' => (string) Str::uuid(), 'fingerprint' => str_repeat('c', 64), 'action' => 'recorded',
                'visibility' => $visibility, 'message' => $message, 'created_at' => '2026-12-30 10:30:00',
            ]);
        }
        $path = self::LIST.'/'.$case->public_id;
        $ownerAuth = $this->headers($owner);
        $delegateAuth = $this->headers($delegate);
        $this->getJson(self::API.'/me', $delegateAuth)->assertOk()
            ->assertJsonFragment(['key' => 'portal.returns.detail', 'clientIds' => [(string) $owner->client_id]]);
        foreach ([$ownerAuth, $delegateAuth] as $headers) {
            $this->getJson($path.'?clientId='.$foreign->client_id, $headers)->assertOk()->assertExactJson([
                'summary' => [
                    'id' => $case->public_id, 'reference' => 'DEV-COMPROBANTE', 'state' => 'inspection',
                    'stateLabel' => 'En inspección', 'linesCount' => 1, 'createdAt' => '2026-12-30T06:00:00Z',
                ],
                'orderReference' => null, 'expeditionReference' => null, 'arrivedAt' => null, 'closedAt' => null,
                'lines' => [['article' => 'Mercancía por identificar', 'expectedUnits' => 46, 'receivedUnits' => null, 'stateLabel' => 'Esperada']],
                'communications' => [['message' => 'Información comunicada', 'decision' => null, 'createdAt' => '2026-12-30T10:30:00Z']],
            ]);
        }
        $this->getJson($path, $this->headers($control))->assertForbidden();
        $this->getJson($path, $this->headers($foreign))->assertNotFound();
        $this->getJson(self::LIST.'/identificador-inválido', $ownerAuth)->assertNotFound();

        $delegate->update(['portal_permissions' => ['reports']]);
        $this->getJson($path, $delegateAuth)->assertForbidden();
        $this->postJson($path, [], $ownerAuth)->assertMethodNotAllowed();
        $this->assertDatabaseCount('return_cases', 1);
        $this->assertDatabaseCount('return_lines', 1);
        $this->assertDatabaseCount('return_events', 2);
        $this->assertDatabaseCount('inventory_movements', 0);
        Notification::assertNothingSent();
    }

    public function test_pilot_and_disabled_autoservice_do_not_advertise_or_expose_returns(): void
    {
        $owner = $this->customer();
        $owner->client->forceFill(['portal_self_service_pilot_enabled' => true])->save();
        $delegate = $this->customer($owner->client, ['returns']);
        $warehouse = Warehouse::factory()->create(['client_id' => null]);
        $case = $this->returned($owner->client_id, $warehouse, 'DEV-HISTORICA');
        $actors = [$this->headers($owner), $this->headers($delegate)];

        config(['wms.client_portal_self_service_pilot_only' => true]);
        foreach ($actors as $headers) {
            $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
            $this->getJson(self::LIST, $headers)->assertNotFound();
            $this->getJson(self::LIST.'/'.$case->public_id, $headers)->assertNotFound();
        }

        config(['wms.client_portal_self_service_enabled' => false, 'wms.client_portal_self_service_pilot_only' => false]);
        foreach ($actors as $headers) {
            $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
            $this->getJson(self::LIST, $headers)->assertNotFound();
            $this->getJson(self::LIST.'/'.$case->public_id, $headers)->assertNotFound();
        }
    }

    private function customer(?Client $client = null, ?array $grants = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', Role::CLIENTE)->sole())->create([
            'client_id' => ($client ?? Client::factory()->create())->id, 'portal_permissions' => $grants,
        ]);
    }

    private function returned(?int $client, Warehouse $warehouse, ?string $reference, string $state = 'inspection'): ReturnCase
    {
        return ReturnCase::query()->create([
            'public_id' => (string) Str::uuid(), 'client_id' => $client, 'warehouse_id' => $warehouse->id,
            'creation_hash' => str_repeat('a', 64), 'external_reference' => $reference, 'kind' => 'unannounced',
            'state' => $state, 'reason' => 'Motivo interno', 'created_at' => '2026-12-30 06:00:00',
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
