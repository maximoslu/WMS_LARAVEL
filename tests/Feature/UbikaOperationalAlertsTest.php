<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\Role;
use App\Models\StockAlertEvent;
use App\Models\StockAlertRule;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class UbikaOperationalAlertsTest extends TestCase
{
    use RefreshDatabase;

    public function test_today_and_filtered_list_use_the_same_unresolved_events_across_pages(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $other = Client::factory()->create();
        $item = Item::factory()->for($client)->create();
        $otherItem = Item::factory()->for($other)->create();
        $rule = $this->rule($client, $item);
        $otherRule = $this->rule($other, $otherItem);
        $creator = $this->user(Role::ALMACEN);
        GoodsReceipt::factory()->for($client)->create(['has_incident' => true, 'incident_notes' => 'Avería ficticia']);
        $pending = $this->event($rule, ['status' => 'acknowledged', 'acknowledged_by' => $creator->id, 'acknowledged_at' => now()]);
        foreach (range(1, 33) as $index) {
            $this->event($rule, ['severity' => 'critical']);
        }
        $this->event($otherRule, ['status' => 'silenced', 'silenced_until' => now()->subMinute()]);
        $this->event($rule, ['status' => 'silenced', 'silenced_until' => now()->addHour()]);
        $this->event($rule, ['status' => 'resolved', 'resolved_at' => now()]);
        $unread = $creator->notifications()->create([
            'id' => (string) Str::uuid(), 'type' => 'fixture', 'data' => ['title' => 'Aviso ficticio'],
        ]);

        $dashboard = $this->actingAs($creator)->get(route('dashboard'))->assertOk();
        $indicators = $dashboard->viewData('todayIndicators');
        $this->assertSame(35, $indicators['stock-alerts']['count']);
        $this->assertSame(1, $indicators['incidents']['count']);
        $dashboard->assertSee($indicators['stock-alerts']['url'])->assertSee('Notificaciones · estado de lectura');
        $this->get($indicators['incidents']['url'])->assertOk()->assertSee('Revisar entrada');
        $this->get($indicators['stock-alerts']['url'])->assertOk()
            ->assertViewHas('events', fn ($events) => $events->count() === 30 && $events->total() === 35)
            ->assertViewHas('eventTotals', fn ($totals) => (int) $totals->critical === 33 && (int) $totals->active === 35);
        $this->get(route('traceability.alerts.index', ['status' => 'pending', 'events_page' => 2]))
            ->assertOk()->assertSee('Reconocida')->assertSee($creator->name)->assertDontSee('Resolver</button>', false);
        $unread->markAsRead();
        $this->assertNull($pending->fresh()->resolved_at);
        $this->get(route('traceability.alerts.index', ['status' => 'pending', 'severity' => 'critical', 'client_id' => $client->id]))
            ->assertOk()->assertViewHas('events', fn ($events) => $events->total() === 33);
        $this->patch(route('traceability.alerts.resolve', $pending))->assertForbidden();
        $this->actingAs($this->user(Role::ADMINISTRACION))->patch(route('traceability.alerts.resolve', $pending))->assertRedirect();
        $this->assertNotNull($pending->fresh()->resolved_at);

        $this->actingAs($this->user(Role::CLIENTE, $other));
        $response = $this->get(route('dashboard'))->assertOk();
        $this->assertArrayNotHasKey('stock-alerts', $response->viewData('todayIndicators'));
        $this->get($indicators['stock-alerts']['url'])->assertForbidden();
        $this->get($indicators['incidents']['url'])->assertForbidden();
    }

    private function user(string $role, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::whereSlug($role)->firstOrFail())->create(['client_id' => $client?->id]);
    }

    private function rule(Client $client, Item $item): StockAlertRule
    {
        return StockAlertRule::query()->create([
            'client_id' => $client->id, 'item_id' => $item->id, 'active' => true,
            'minimum_units' => 100, 'severity' => 'warning', 'cooldown_minutes' => 60,
        ]);
    }

    private function event(StockAlertRule $rule, array $attributes): StockAlertEvent
    {
        return StockAlertEvent::query()->create($attributes + [
            'uuid' => (string) Str::uuid(), 'stock_alert_rule_id' => $rule->id,
            'client_id' => $rule->client_id, 'item_id' => $rule->item_id,
            'severity' => 'warning', 'status' => 'warning',
            'reason' => 'Umbral ficticio', 'triggered_at' => now(),
        ]);
    }
}
