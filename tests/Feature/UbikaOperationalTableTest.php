<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UbikaOperationalTableTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_tabs_sort_and_csv_share_the_authorized_company_scope(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $own = Client::factory()->create();
        $other = Client::factory()->create();
        $client = User::factory()->withRole(Role::whereSlug(Role::CLIENTE)->firstOrFail())
            ->for($own)->create();

        $older = MerchandiseRequest::factory()->for($own)->create(['created_at' => now()->subDays(2)]);
        $newer = MerchandiseRequest::factory()->for($own)->create(['created_at' => now()->subDay()]);
        MerchandiseRequest::factory()->for($own)->create(['status' => MerchandiseRequest::STATUS_DRAFT]);
        $foreign = MerchandiseRequest::factory()->for($other)->create();

        $filters = ['status' => MerchandiseRequest::STATUS_PENDING, 'sort' => 'date-asc', 'client_id' => $other->id];
        $this->actingAs($client)->get(route('merchandise-requests.index', $filters))
            ->assertOk()
            ->assertViewHas('operationalCounts', fn (array $counts): bool => $counts['all'] === 3 && $counts['pending'] === 2 && $counts['draft'] === 1)
            ->assertViewHas('requests', fn ($orders): bool => $orders->total() === 2 && $orders->pluck('id')->all() === [$older->id, $newer->id]);

        $csv = $this->get(route('merchandise-requests.index', [...$filters, 'export' => 'csv']));
        $csv->assertOk()->assertDownload('pedidos-filtrados.csv');
        $this->assertStringContainsString($older->referenceCode(), $csv->streamedContent());
        $this->assertStringContainsString($newer->referenceCode(), $csv->streamedContent());
        $this->assertStringNotContainsString($foreign->referenceCode(), $csv->streamedContent());
    }
}
