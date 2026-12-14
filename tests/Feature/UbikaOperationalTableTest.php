<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\StockPallet;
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
            ->assertViewHas('requests', fn ($orders): bool => $orders->total() === 2 && $orders->pluck('id')->all() === [$older->id, $newer->id])
            ->assertDontSee('name="client_id"', false)
            ->assertDontSee('client_id='.$other->id, false);

        $this->from(route('merchandise-requests.index', $filters))
            ->get(route('merchandise-requests.show', $older))
            ->assertOk()->assertSee(route('merchandise-requests.index', ['status' => $filters['status'], 'sort' => $filters['sort']]))
            ->assertDontSee('client_id='.$other->id, false);

        $csv = $this->get(route('merchandise-requests.index', [...$filters, 'export' => 'csv']));
        $csv->assertOk()->assertDownload('pedidos-filtrados.csv');
        $this->assertStringContainsString($older->referenceCode(), $csv->streamedContent());
        $this->assertStringContainsString($newer->referenceCode(), $csv->streamedContent());
        $this->assertStringNotContainsString($foreign->referenceCode(), $csv->streamedContent());
    }

    public function test_order_pagination_and_chunked_csv_remain_consistent_at_volume(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        [$own, $other] = Client::factory()->count(2)->create()->all();
        $client = User::factory()->withRole(Role::whereSlug(Role::CLIENTE)->firstOrFail())->for($own)->create();

        foreach ([$own, $other] as $company) {
            for ($offset = 0; $offset < 600; $offset += 100) {
                $rows = [];
                for ($index = $offset; $index < $offset + 100; $index++) {
                    $rows[] = [
                        'client_id' => $company->id,
                        'requested_by' => $client->id,
                        'status' => $index % 2 === 0 ? MerchandiseRequest::STATUS_PENDING : MerchandiseRequest::STATUS_DRAFT,
                        'requested_date' => '2025-01-01',
                        'created_at' => '2025-01-01 10:00:00',
                        'updated_at' => '2025-01-01 10:00:00',
                    ];
                }
                MerchandiseRequest::query()->insert($rows);
            }
        }

        $filters = ['status' => 'pending', 'sort' => 'date-asc', 'page' => 2];
        $this->actingAs($client)->get(route('merchandise-requests.index', $filters))->assertOk()
            ->assertViewHas('operationalCounts', fn (array $counts): bool => $counts['all'] === 600 && $counts['pending'] === 300 && $counts['draft'] === 300)
            ->assertViewHas('requests', fn ($orders): bool => $orders->total() === 300
                && $orders->currentPage() === 2 && $orders->count() === 12
                && str_contains($orders->nextPageUrl(), 'status=pending')
                && str_contains($orders->nextPageUrl(), 'sort=date-asc'));
        $csv = $this->get(route('merchandise-requests.index', [...$filters, 'export' => 'csv']))->assertOk()->streamedContent();
        $this->assertCount(301, explode("\n", trim($csv)));
    }

    public function test_internal_lists_keep_filters_and_protect_csv_routes(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $own = Client::factory()->create(['name' => 'Empresa Tabla']);
        $other = Client::factory()->create(['name' => 'Empresa Ajena']);
        GoodsReceipt::factory()->for($own)->create(['receipt_number' => 'LISTADO-ENTRADA']);
        GoodsReceipt::factory()->for($other)->create(['receipt_number' => 'AJENA-ENTRADA']);
        GoodsDispatch::factory()->for($own)->create(['dispatch_number' => 'LISTADO-SALIDA']);
        GoodsDispatch::factory()->for($other)->create(['dispatch_number' => 'AJENA-SALIDA']);

        $portal = User::factory()->withRole(Role::whereSlug(Role::CLIENTE)->firstOrFail())->for($own)->create();
        foreach (['goods-receipts.index', 'dispatches.index', 'clients.index'] as $name) {
            $this->actingAs($portal)->get(route($name, ['export' => 'csv']))->assertForbidden();
        }

        $admin = User::factory()->withRole(Role::whereSlug(Role::ADMINISTRACION)->firstOrFail())->create();
        $this->actingAs($admin);
        foreach (['goods-receipts.index' => 'LISTADO-ENTRADA', 'dispatches.index' => 'LISTADO-SALIDA'] as $name => $reference) {
            $filters = ['search' => 'LISTADO', 'client_id' => $own->id, 'status' => 'draft'];
            $this->get(route($name, $filters))->assertOk()
                ->assertViewHas('operationalCounts', fn (array $count): bool => $count['draft'] === 1 && $count['all'] === 1);
            $csv = $this->get(route($name, [...$filters, 'export' => 'csv']))->assertOk();
            $this->assertStringContainsString($reference, $csv->streamedContent());
            $this->assertStringNotContainsString('AJENA-', $csv->streamedContent());
        }
        $this->get(route('clients.index', ['search' => 'Empresa Tabla', 'status' => 'all']))->assertOk()
            ->assertViewHas('operationalCounts', fn (array $count): bool => $count['all'] === 1);
    }

    public function test_stock_all_view_and_csv_include_unstocked_items_once(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $warehouseUser = User::factory()->withRole(Role::whereSlug(Role::ALMACEN)->firstOrFail())->create();
        $stocked = Item::factory()->for($client)->create(['sku' => 'ALFA-TABLA']);
        Item::factory()->for($client)->create(['sku' => 'BETA-TABLA']);
        StockPallet::factory()->for($stocked)->create(['client_id' => $client->id, 'lot' => 'Z-01']);
        $filters = ['client_id' => $client->id, 'search' => 'TABLA', 'stock_state' => 'all', 'sort' => 'lot-desc'];

        $this->actingAs($warehouseUser)->get(route('stock.index', $filters))
            ->assertOk()->assertViewHas('operationalCounts', ['all' => 2, 'with_stock' => 1, 'without_stock' => 1])
            ->assertViewHas('paginator', fn ($paginator) => $paginator->total() === 2);
        $csv = $this->get(route('stock.index', [...$filters, 'export' => 'csv']))->assertOk()->streamedContent();
        $this->assertSame(1, substr_count($csv, 'ALFA-TABLA'));
        $this->assertSame(1, substr_count($csv, 'BETA-TABLA'));
    }

    public function test_stock_csv_preserves_portal_scope_and_lot_filters(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        [$own, $other] = Client::factory()->count(2)->create()->all();
        $client = User::factory()->withRole(Role::whereSlug(Role::CLIENTE)->firstOrFail())->for($own)->create();
        foreach ([[$own, 'SKU-PROPIO', 'LOTE-COMUN'], [$own, 'SKU-OTRO', 'LOTE-DIFERENTE'], [$other, 'SKU-AJENO', 'LOTE-COMUN']] as [$company, $sku, $lot]) {
            $item = Item::factory()->for($company)->create(['sku' => $sku]);
            StockPallet::factory()->for($item)->create(['client_id' => $company->id, 'lot' => $lot]);
        }

        $filters = ['lot' => 'LOTE-COMUN', 'stock_state' => 'with_stock', 'sort' => 'lot-desc', 'client_id' => $other->id];
        $this->actingAs($client)->get(route('stock.index', $filters))->assertOk()
            ->assertViewHas('operationalCounts', fn (array $counts): bool => $counts['with_stock'] === 1);
        $csv = $this->get(route('stock.index', [...$filters, 'export' => 'csv']))->assertOk();
        $this->assertStringContainsString('SKU-PROPIO', $csv->streamedContent());
        $this->assertStringNotContainsString('SKU-AJENO', $csv->streamedContent());
        $this->assertStringNotContainsString('SKU-OTRO', $csv->streamedContent());
    }
}
