<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InboundNotice;
use App\Models\InboundNoticeAlert;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class InboundNoticeAlertTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-29 12:00:00', 'Europe/Madrid'));
    }

    public function test_evaluation_uses_expected_date_and_per_article_pending_quantity_without_duplicates(): void
    {
        Mail::fake();
        Queue::fake();
        [$actor, $client, $warehouse, $item] = $this->scope();
        $secondItem = Item::factory()->for($client)->create();

        $late = $this->notice($actor, $client, $warehouse, $item, '2026-12-28');
        $late->lines()->create(['item_id' => $secondItem->id, 'expected_units' => 4]);
        $this->arrive($late, $item, 12);
        $this->arrive($late, $secondItem, 1);
        $this->arrive($late, $secondItem, 4, GoodsReceipt::STATUS_CANCELLED);

        $today = $this->notice($actor, $client, $warehouse, $item, '2026-12-29');
        $future = $this->notice($actor, $client, $warehouse, $item, '2026-12-30');
        $undated = $this->notice($actor, $client, $warehouse, $item, null);
        $complete = $this->notice($actor, $client, $warehouse, $item, '2026-12-27');
        $this->arrive($complete, $item, 10, GoodsReceipt::STATUS_CONFIRMED);

        $this->artisan('wms:inbound-notice-alerts:evaluate')->expectsOutput('2 avisos de recepción evaluados.')->assertSuccessful();
        $this->artisan('wms:inbound-notice-alerts:evaluate')->assertSuccessful();

        $this->assertDatabaseCount('inbound_notice_alerts', 2);
        $this->assertDatabaseHas('inbound_notice_alerts', [
            'inbound_notice_id' => $late->id, 'pending_units' => 3, 'priority' => InboundNoticeAlert::OVERDUE,
        ]);
        $this->assertDatabaseHas('inbound_notice_alerts', [
            'inbound_notice_id' => $today->id, 'pending_units' => 10, 'priority' => InboundNoticeAlert::DUE_TODAY,
        ]);
        foreach ([$future, $undated, $complete] as $notice) {
            $this->assertDatabaseMissing('inbound_notice_alerts', ['inbound_notice_id' => $notice->id]);
        }
        $this->assertSame(2, AuditLog::query()->where('event', 'inbound_alert_opened')->count());
        $this->assertDatabaseCount('inventory_movements', 0);
        Mail::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_acknowledgement_is_idempotent_and_resolution_requires_source_change(): void
    {
        [$actor, $client, $warehouse, $item] = $this->scope();
        $notice = $this->notice($actor, $client, $warehouse, $item, '2026-12-28');
        $this->artisan('wms:inbound-notice-alerts:evaluate')->assertSuccessful();
        $alert = InboundNoticeAlert::query()->sole();
        $this->actingAs($actor);

        $this->get(route('inbound-notices.alerts.index'))->assertOk()
            ->assertSee($notice->referenceCode())->assertSee(route('inbound-notices.show', $notice), false);
        $review = route('inbound-notices.alerts.review', $alert);
        $show = route('inbound-notices.alerts.show', $alert);
        $this->post($review, ['action' => 'acknowledge'])->assertRedirect($show);
        $this->post($review, ['action' => 'acknowledge'])->assertRedirect($show);
        $this->assertSame(1, AuditLog::query()->where('event', 'inbound_alert_acknowledged')->count());
        $current = $alert->fresh();
        $this->assertNotNull($current->acknowledged_at);
        $this->assertSame($actor->id, $current->acknowledged_by);
        $this->assertNull($current->resolved_at);

        $this->post($review, ['action' => 'check'])->assertRedirect($show)
            ->assertSessionHas('status', 'El aviso sigue en fecha de alerta y tiene unidades pendientes.');
        $this->assertNull($alert->fresh()->resolved_at);

        $receipt = $this->arrive($notice, $item, 10);
        $this->post($review, ['action' => 'check'])->assertRedirect($show);
        $this->get($show)->assertOk()->assertSee('Resuelta')->assertSee('Registro de llegada completo para el aviso.');
        $this->artisan('wms:inbound-notice-alerts:evaluate')->assertSuccessful();
        $this->assertSame(1, AuditLog::query()->where('event', 'inbound_alert_resolved')->count());
        $this->assertSame(0, $alert->fresh()->pending_units);

        $receipt->update(['status' => GoodsReceipt::STATUS_CANCELLED]);
        $this->artisan('wms:inbound-notice-alerts:evaluate')->assertSuccessful();
        $this->artisan('wms:inbound-notice-alerts:evaluate')->assertSuccessful();
        $reopened = InboundNoticeAlert::query()->sole();
        $this->assertSame($alert->id, $reopened->id);
        $this->assertNull($reopened->acknowledged_at);
        $this->assertNull($reopened->resolved_at);
        $this->assertSame(1, AuditLog::query()->where('event', 'inbound_alert_reopened')->count());
        $this->assertDatabaseCount('stock_reservations', 0);
    }

    public function test_midnight_escalation_requires_review_again_without_a_new_record(): void
    {
        [$actor, $client, $warehouse, $item] = $this->scope();
        $this->notice($actor, $client, $warehouse, $item, '2026-12-29');
        $this->artisan('wms:inbound-notice-alerts:evaluate')->assertSuccessful();
        $alert = InboundNoticeAlert::query()->sole();
        $this->actingAs($actor)
            ->post(route('inbound-notices.alerts.review', $alert), ['action' => 'acknowledge'])
            ->assertRedirect(route('inbound-notices.alerts.show', $alert));

        $this->travelTo(Carbon::parse('2026-12-29 23:01:00', 'UTC'));
        $this->artisan('wms:inbound-notice-alerts:evaluate')->assertSuccessful();
        $updated = InboundNoticeAlert::query()->sole();
        $this->assertSame($alert->id, $updated->id);
        $this->assertSame(InboundNoticeAlert::OVERDUE, $updated->priority);
        $this->assertNull($updated->acknowledged_at);
        $this->assertSame(1, AuditLog::query()->where('event', 'inbound_alert_priority_changed')->count());
    }

    public function test_alerts_keep_the_notice_owner_scope_and_revoke_stale_access(): void
    {
        [$actor, $client, $warehouse, $item] = $this->scope();
        [$otherActor, $otherClient, $otherWarehouse, $otherItem] = $this->scope();
        $own = $this->notice($actor, $client, $warehouse, $item, '2026-12-28');
        $other = $this->notice($otherActor, $otherClient, $otherWarehouse, $otherItem, '2026-12-28');
        $this->artisan('wms:inbound-notice-alerts:evaluate')->assertSuccessful();
        $ownAlert = InboundNoticeAlert::query()->where('inbound_notice_id', $own->id)->sole();
        $otherAlert = InboundNoticeAlert::query()->where('inbound_notice_id', $other->id)->sole();

        $this->actingAs($actor)->get(route('inbound-notices.alerts.index'))->assertOk()
            ->assertSee($own->referenceCode())->assertDontSee($other->referenceCode());
        $this->get(route('inbound-notices.alerts.show', $otherAlert))->assertNotFound();
        $this->post(route('inbound-notices.alerts.review', $otherAlert), ['action' => 'acknowledge'])->assertNotFound();

        OperationalTaskScope::query()->where('user_id', $actor->id)->update(['enabled' => false]);
        $this->get(route('inbound-notices.alerts.show', $ownAlert))->assertNotFound();
        $this->post(route('inbound-notices.alerts.review', $ownAlert), ['action' => 'acknowledge'])->assertNotFound();
        $this->assertDatabaseMissing('audit_logs', ['event' => 'inbound_alert_acknowledged']);

        $role = Role::query()->where('slug', Role::CLIENTE)->sole();
        $customer = User::factory()->withRole($role)->for($client)->create(['active' => true]);
        $this->actingAs($customer)->get(route('inbound-notices.alerts.index'))->assertForbidden();
    }

    private function scope(): array
    {
        $client = Client::factory()->create(['active' => true]);
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $item = Item::factory()->for($client)->create();
        $role = Role::query()->where('slug', Role::ADMINISTRACION)->sole();
        $actor = User::factory()->withRole($role)->create(['active' => true]);
        OperationalTaskScope::query()->create([
            'user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
        ]);

        return [$actor, $client, $warehouse, $item];
    }

    private function notice(User $actor, Client $client, Warehouse $warehouse, Item $item, ?string $date): InboundNotice
    {
        $notice = InboundNotice::query()->create([
            'created_by' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'expected_on' => $date,
        ]);
        $notice->lines()->create(['item_id' => $item->id, 'expected_units' => 10]);

        return $notice;
    }

    private function arrive(InboundNotice $notice, Item $item, int $quantity, string $status = GoodsReceipt::STATUS_PENDING_REVIEW): GoodsReceipt
    {
        $receipt = GoodsReceipt::factory()->create([
            'client_id' => $notice->client_id, 'supplier_id' => null, 'status' => $status,
        ]);
        $receipt->forceFill(['inbound_notice_id' => $notice->id])->save();
        $location = Location::factory()->for($notice->warehouse)->create(['code' => 'AVISO-'.$receipt->id]);
        GoodsReceiptLine::factory()->create([
            'goods_receipt_id' => $receipt->id, 'item_id' => $item->id, 'location_id' => $location->id,
            'quantity_units' => $quantity, 'units_per_pallet' => 0, 'pallet_count' => 0, 'pico_units' => 0,
        ]);

        return $receipt;
    }
}
