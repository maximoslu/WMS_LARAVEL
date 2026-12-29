<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\ClientExperience\ExperienceOrderTiming;
use App\Services\ClientExperience\ExperienceStatistics;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class ClientExperienceOrderTimingTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_form_time_survives_validation_and_counts_a_form_once(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        [$customer, $item] = $this->customer();
        $create = route('merchandise-requests.create');
        $store = route('merchandise-requests.store');
        $at = CarbonImmutable::parse('2026-12-29 11:00:00', 'Europe/Madrid');
        $this->travelTo($at);
        $token = $this->token($this->actingAs($customer)->get($create)->assertOk());

        $this->travelTo($at->addSeconds(25));
        $this->from($create)->post($store, ['submit_action' => 'submit', ExperienceOrderTiming::FIELD => $token])
            ->assertRedirect($create)->assertSessionHasErrors();
        $this->assertSame($token, $this->token($this->get($create)->assertOk()));
        $this->assertDatabaseMissing('client_experience_daily_metrics', ['metric' => ExperienceStatistics::ORDER_FORM_DURATION]);

        $this->travelTo($at->addSeconds(89));
        $this->post($store, $this->payload($item, $token))->assertRedirect();
        $this->assertDatabaseHas('client_experience_daily_metrics', ['metric' => ExperienceStatistics::ORDER_FORM_DURATION, 'samples' => 1, 'total' => 89_000]);

        $this->travelTo($at->addSeconds(95));
        $this->post($store, $this->payload($item, $token))->assertRedirect();
        $this->assertDatabaseHas('client_experience_daily_metrics', ['metric' => ExperienceStatistics::ORDER_FORM_DURATION, 'samples' => 1, 'total' => 89_000]);
    }

    public function test_foreign_and_expired_timing_never_prevent_an_ordinary_order(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        [$first, $firstItem] = $this->customer();
        [$second, $secondItem] = $this->customer();
        $at = CarbonImmutable::parse('2026-12-29 11:00:00', 'Europe/Madrid');
        $this->travelTo($at);
        $token = $this->token($this->actingAs($first)->get(route('merchandise-requests.create'))->assertOk());

        $this->travelTo($at->addMinute());
        $this->actingAs($second)->post(route('merchandise-requests.store'), $this->payload($secondItem, $token))->assertRedirect();
        $this->travelTo($at->addMinutes(31));
        $this->actingAs($first)->post(route('merchandise-requests.store'), $this->payload($firstItem, $token))->assertRedirect();
        $this->assertDatabaseCount('merchandise_requests', 2);
        $this->assertDatabaseMissing('client_experience_daily_metrics', ['metric' => ExperienceStatistics::ORDER_FORM_DURATION]);
    }

    public function test_a_draft_uses_only_its_own_form_and_saving_it_preserves_the_sample(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        [$customer, $item] = $this->customer();
        [$first, $second] = MerchandiseRequest::factory()->count(2)->create([
            'client_id' => $customer->client_id, 'requested_by' => $customer->id, 'status' => MerchandiseRequest::STATUS_DRAFT,
        ])->all();
        $at = CarbonImmutable::parse('2026-12-29 11:00:00', 'Europe/Madrid');
        $this->travelTo($at);
        $this->actingAs($customer);
        $token = $this->token($this->get(route('merchandise-requests.draft.edit', $first))->assertOk());

        $this->travelTo($at->addSeconds(25));
        $this->patch(route('merchandise-requests.draft.update', $first), [
            ...$this->payload($item, $token), 'submit_action' => 'draft',
        ])->assertRedirect();
        $this->patch(route('merchandise-requests.draft.update', $second), $this->payload($item, $token))->assertRedirect();
        $this->assertSame(MerchandiseRequest::STATUS_PENDING, $second->fresh()->status);
        $this->assertDatabaseMissing('client_experience_daily_metrics', ['metric' => ExperienceStatistics::ORDER_FORM_DURATION]);

        $this->travelTo($at->addSeconds(130));
        $this->patch(route('merchandise-requests.draft.update', $first), $this->payload($item, $token))->assertRedirect();
        $this->assertSame(MerchandiseRequest::STATUS_PENDING, $first->fresh()->status);
        $this->assertDatabaseHas('client_experience_daily_metrics', ['metric' => ExperienceStatistics::ORDER_FORM_DURATION, 'samples' => 1, 'total' => 130_000]);
    }

    private function token(TestResponse $response): string
    {
        preg_match('/name="experience_form" value="([a-f0-9-]+)"/', (string) $response->getContent(), $matches);
        $this->assertArrayHasKey(1, $matches);

        return $matches[1];
    }

    private function customer(): array
    {
        $client = Client::factory()->create();
        $person = User::factory()->withRole(Role::whereSlug(Role::CLIENTE)->firstOrFail())->create(['client_id' => $client->id]);
        $item = Item::factory()->for($client)->create(['units_per_pallet' => 100]);
        StockPallet::factory()->for($client)->for($item)->create([
            'units_per_pallet' => 100, 'quantity_units' => 500, 'full_pallets' => 5, 'warehouse_pallets' => 5, 'peak_1' => 0,
        ]);

        return [$person, $item];
    }

    private function payload(Item $item, string $token): array
    {
        return [
            'submit_action' => 'submit', 'service_level' => 'standard_24h', ExperienceOrderTiming::FIELD => $token,
            'lines' => ['line_1' => ['item_id' => $item->id, 'line_type' => 'pallet', 'quantity' => 1]],
        ];
    }
}
