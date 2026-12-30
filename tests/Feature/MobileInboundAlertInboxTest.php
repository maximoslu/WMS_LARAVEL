<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\InboundNotice;
use App\Models\InboundNoticeAlert;
use App\Models\Item;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\InboundNoticeAlerts;
use App\Services\Mobile\MobileSessionService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class MobileInboundAlertInboxTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Fixture-only-inbox-testing-831';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        config(['mobile.inbound_inbox' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-12-30 12:00', 'Europe/Madrid'));
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        Notification::fake();
    }

    public function test_duplicate_open_and_read_keep_one_personal_marker_without_wms_acknowledgement(): void
    {
        [$actor, $client, $warehouse] = $this->scope();
        $notice = $this->notice($actor, $client, $warehouse);
        $peer = $this->operator();
        $this->allow($peer, $client, $warehouse);
        $this->evaluate();
        $this->authenticate($actor);
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonFragment(['key' => 'notifications.inbound']);
        config(['mobile.inbound_inbox' => false]);
        $this->getJson('/api/mobile/v1/notifications')->assertNotFound();
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonMissing(['key' => 'notifications.inbound']);
        config(['mobile.inbound_inbox' => true]);

        $listed = $this->getJson('/api/mobile/v1/notifications?limit=1')->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.noticeReference', $notice->referenceCode())
            ->assertJsonPath('items.0.kind', 'inbound_notice_alert')
            ->assertJsonPath('items.0.readAt', null)
            ->assertJsonPath('nextPage', null)->json('items.0');
        $path = '/api/mobile/v1/notifications/'.$listed['reference'];
        $this->getJson($path)->assertOk()->assertJsonPath('id', $listed['id'])->assertJsonPath('readAt', null);
        $this->markRead($path)->assertNoContent();
        $read = $this->getJson($path)->assertOk()->json('readAt');
        $this->assertIsString($read);

        $this->travel(2)->minutes();
        $this->evaluate();
        $this->markRead($path)->assertNoContent();
        $this->getJson('/api/mobile/v1/notifications')->assertOk()
            ->assertJsonPath('items.0.id', $listed['id'])->assertJsonPath('items.0.readAt', $read);
        $this->assertDatabaseCount('inbound_notice_alerts', 1);
        $this->assertDatabaseCount('mobile_inbound_alert_reads', 1);
        $this->assertNull(InboundNoticeAlert::query()->sole()->acknowledged_at);

        $this->authenticate($peer);
        $this->getJson($path)->assertNotFound();
        $this->markRead($path)->assertNotFound();
        $this->getJson('/api/mobile/v1/notifications')->assertOk()->assertJsonPath('items.0.readAt', null);
        Notification::assertNothingSent();
    }

    public function test_unread_filter_paginates_personal_unread_alerts_inside_the_current_scope(): void
    {
        [$actor, $client, $warehouse] = $this->scope();
        $oldest = $this->notice($actor, $client, $warehouse);
        $second = $this->notice($actor, $client, $warehouse);
        $newest = $this->notice($actor, $client, $warehouse);
        [$outsider, $otherClient, $otherWarehouse] = $this->scope();
        $this->notice($outsider, $otherClient, $otherWarehouse);
        $peer = $this->operator();
        $this->allow($peer, $client, $warehouse);
        $this->evaluate();
        $this->authenticate($actor);

        $path = '/api/mobile/v1/notifications';
        $read = $this->getJson($path.'?state=all&limit=1')->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.noticeReference', $newest->referenceCode())->json('items.0.reference');
        $this->markRead($path.'/'.$read)->assertNoContent();

        $this->getJson($path.'?state=unread&limit=1')->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.noticeReference', $second->referenceCode())
            ->assertJsonPath('items.0.readAt', null)->assertJsonPath('page', 1)->assertJsonPath('nextPage', 2);
        $this->getJson($path.'?state=unread&limit=1&page=2')->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.noticeReference', $oldest->referenceCode())
            ->assertJsonPath('page', 2)->assertJsonPath('nextPage', null);
        $this->getJson($path.'?state=unread&limit=1&page=3')->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($path.'?state=read')->assertUnprocessable();

        $this->authenticate($peer);
        $this->getJson($path.'?state=unread&limit=1')->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.noticeReference', $newest->referenceCode())->assertJsonPath('items.0.readAt', null);
        Notification::assertNothingSent();
    }

    public function test_generation_and_scope_are_revalidated_when_accessing_an_old_reference(): void
    {
        [$actor, $client, $warehouse, $scope] = $this->scope();
        [$peer, $otherClient, $otherWarehouse] = $this->scope();
        $own = $this->notice($actor, $client, $warehouse);
        $this->notice($peer, $otherClient, $otherWarehouse);
        $otherOwnWarehouse = Warehouse::factory()->for($client)->create(['code' => 'MOB-INBOX-SECONDARY', 'active' => true]);
        $this->allow($actor, $client, $otherOwnWarehouse);
        $this->evaluate();
        $this->authenticate($actor);

        $first = $this->getJson('/api/mobile/v1/notifications')->assertOk()->assertJsonCount(1, 'items')->json('items.0');
        $old = '/api/mobile/v1/notifications/'.$first['reference'];
        $this->markRead($old)->assertNoContent();

        $own->update(['expected_on' => '2026-12-29']);
        $this->evaluate();
        $this->getJson($old)->assertNotFound();
        $this->markRead($old)->assertNotFound();
        $second = $this->getJson('/api/mobile/v1/notifications?state=unread')->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.priority', 'overdue')->assertJsonPath('items.0.readAt', null)->json('items.0');
        $this->assertNotSame($first['id'], $second['id']);
        $now = '/api/mobile/v1/notifications/'.$second['reference'];
        $this->markRead($now)->assertNoContent();
        $this->assertDatabaseCount('mobile_inbound_alert_reads', 1);

        $scope->update(['enabled' => false]);
        $this->getJson('/api/mobile/v1/notifications')->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($now)->assertNotFound();
        $this->markRead($now)->assertNotFound();

        $customer = $this->operator(Role::CLIENTE, $client);
        $this->authenticate($customer);
        $this->getJson('/api/mobile/v1/notifications')->assertForbidden();
        Notification::assertNothingSent();
    }

    public function test_resolved_alert_is_hidden_and_same_second_reopening_is_a_new_notification(): void
    {
        [$actor, $client, $warehouse] = $this->scope();
        $notice = $this->notice($actor, $client, $warehouse);
        $this->evaluate();
        $this->authenticate($actor);
        $existing = $this->getJson('/api/mobile/v1/notifications')->assertOk()->json('items.0');
        $path = '/api/mobile/v1/notifications/'.$existing['reference'];
        $this->markRead($path)->assertNoContent();

        $notice->update(['expected_on' => '2027-01-03']);
        $this->evaluate();
        $this->getJson('/api/mobile/v1/notifications')->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($path)->assertNotFound();

        $notice->update(['expected_on' => '2026-12-30']);
        $this->evaluate();
        $this->getJson($path)->assertNotFound();
        $new = $this->getJson('/api/mobile/v1/notifications?state=unread')->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.readAt', null)->json('items.0');
        $this->assertSame($existing['openedAt'], $new['openedAt']);
        $this->assertNotSame($existing['id'], $new['id']);
        $this->assertDatabaseCount('inbound_notice_alerts', 1);
        Notification::assertNothingSent();
    }

    private function scope(): array
    {
        $client = Client::factory()->create(['active' => true]);
        $warehouse = Warehouse::factory()->for($client)->create(['code' => 'MOB-INBOX-PRIMARY', 'active' => true]);
        $actor = $this->operator();

        return [$actor, $client, $warehouse, $this->allow($actor, $client, $warehouse)];
    }

    private function allow(User $actor, Client $client, Warehouse $warehouse): OperationalTaskScope
    {
        return OperationalTaskScope::query()->create([
            'user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
        ]);
    }

    private function operator(string $role = Role::ALMACEN, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
            'active' => true, 'client_id' => $client?->id, 'password' => self::PASSWORD,
        ]);
    }

    private function notice(User $actor, Client $client, Warehouse $warehouse): InboundNotice
    {
        $notice = InboundNotice::query()->create([
            'created_by' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id,
            'expected_on' => '2026-12-30',
        ]);
        $notice->lines()->create(['item_id' => Item::factory()->for($client)->create()->id, 'expected_units' => 10]);

        return $notice;
    }

    private function evaluate(): void
    {
        app(InboundNoticeAlerts::class)->evaluate();
    }

    private function authenticate(User $actor): void
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('/api/mobile/v1/auth/sessions', 'POST'),
            $actor->email,
            self::PASSWORD,
            ['id' => 'fixture-inbox', 'platform' => 'web'],
        );
        $this->withToken($session['accessToken']);
    }

    private function markRead(string $path): TestResponse
    {
        return $this->call('POST', $path.'/read',
            server: $this->transformHeadersToServerVars(['Content-Type' => 'application/json']), content: '{}',
        );
    }
}
