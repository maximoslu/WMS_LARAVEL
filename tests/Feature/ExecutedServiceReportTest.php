<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\Role;
use App\Models\User;
use App\Services\DailyOperations\BillingSources;
use App\Services\DailyOperations\DailyOperationTotalsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\LogisticsBillingFixture;
use Tests\TestCase;

class ExecutedServiceReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_reconciles_source_documents_and_only_reads_the_selected_client_month(): void
    {
        $this->withoutVite();
        ['client' => $client, 'admin' => $admin, 'receipt' => $receipt, 'dispatch' => $dispatch] = LogisticsBillingFixture::make();
        $month = LogisticsBillingFixture::MONTH;
        $filter = ['client_id' => $client->id, 'month' => $month];
        $other = Client::factory()->create();
        foreach ([
            ['AJENA-NOV', $other, '2026-11-18', GoodsReceipt::STATUS_CONFIRMED],
            ['PROPIA-DIC', $client, '2026-12-01', GoodsReceipt::STATUS_CONFIRMED],
            ['PROPIA-BORRADOR', $client, '2026-11-18', GoodsReceipt::STATUS_DRAFT],
        ] as [$reference, $owner, $date, $status]) {
            GoodsReceipt::factory()->for($owner)->create([
                'receipt_number' => $reference, 'received_at' => $date, 'status' => $status, 'created_by' => $admin->id,
            ]);
        }
        $receipt->update(['receipt_number' => '=ENT-FICTICIA']);
        $line = $receipt->lines()->firstOrFail();
        DB::table('inventory_movements')->insert([
            'uuid' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'idempotency_key' => 'inconsistent-fixture-'.Str::uuid(),
            'client_id' => $other->id,
            'movement_type' => InventoryMovement::RECEIPT,
            'source_type' => $receipt->getMorphClass(),
            'source_id' => $receipt->id,
            'source_line_type' => $line->getMorphClass(),
            'source_line_id' => $line->id,
            'units_delta' => 0,
            'warehouse_pallets_delta' => 200,
            'effective_at' => '2026-11-18 17:00:00',
            'recorded_at' => '2026-11-18 17:00:00',
        ]);
        $movements = InventoryMovement::count();
        $audits = DB::table('audit_logs')->count();

        $response = $this->actingAs($admin)->get(route('daily-operations.executed-services', $filter))
            ->assertOk()->assertSee('=ENT-FICTICIA')->assertDontSee('AJENA-NOV')
            ->assertDontSee('PROPIA-DIC')->assertDontSee('PROPIA-BORRADOR');
        $summary = $response->viewData('summary');
        $this->assertSame(['records' => 1, 'units' => ['pallet' => 8, 'unit' => 800, 'movement' => 1]], $summary['receipt']);
        $this->assertSame(8, app(DailyOperationTotalsService::class)->receiptLogisticUnits($receipt));
        $this->assertSame(['records' => 30, 'units' => ['pallet_day' => 240]], $summary['storage']);
        $this->assertSame(['records' => 1, 'units' => ['unit' => 126, 'movement' => 1]], $summary['picking']);
        $this->assertSame(['records' => 1, 'units' => ['parcel' => 2, 'movement' => 1]], $summary['packing']);
        $this->assertSame(2, $summary['dispatch']['units']['parcel']);
        $this->assertSame(34, $response->viewData('records')->total());
        $this->get(route('daily-operations.executed-services', $filter + ['page' => 2]))
            ->assertOk()->assertSee('dispatch:'.$dispatch)->assertDontSee('=ENT-FICTICIA');
        $csv = $this->get(route('daily-operations.executed-services', $filter + ['format' => 'csv']))
            ->assertOk()->assertDownload("servicios-ejecutados-{$client->id}-{$month}.csv")->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString(";800;receipt:{$receipt->id};'=ENT-FICTICIA", $csv);
        $this->assertStringContainsString(";2;dispatch:{$dispatch};", $csv);
        $this->assertStringNotContainsString('AJENA-NOV', $csv);
        $this->assertStringNotContainsString('PROPIA-DIC', $csv);
        $this->assertStringNotContainsString('PROPIA-BORRADOR', $csv);
        $this->assertDatabaseCount('inventory_movements', $movements);
        $this->assertDatabaseCount('audit_logs', $audits);
        $this->assertDatabaseCount('billing_periods', 0);
        $this->assertDatabaseCount('billing_operations', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_report_requires_the_existing_administration_role_and_client_scope(): void
    {
        $this->withoutVite();
        ['client' => $client, 'operator' => $operator] = LogisticsBillingFixture::make();
        $adminRole = Role::query()->where('slug', Role::ADMINISTRACION)->sole();
        $scoped = User::factory()->for($client)->withRole($adminRole)->create(['active' => true]);
        $inactive = User::factory()->withRole($adminRole)->create(['active' => false]);
        $foreign = Client::factory()->create();
        $filter = ['client_id' => $client->id, 'month' => LogisticsBillingFixture::MONTH];

        $this->actingAs($operator)->get(route('daily-operations.executed-services', $filter))->assertForbidden();
        $this->actingAs($scoped)->get(route('daily-operations.executed-services', $filter))->assertOk()
            ->assertViewHas('clients', fn ($clients) => $clients->modelKeys() === [$client->id]);
        $this->get(route('daily-operations.executed-services', ['client_id' => $foreign->id]))->assertNotFound();
        $this->get(route('daily-operations.executed-services', ['client_id' => $foreign->id, 'format' => 'csv']))->assertNotFound();
        $this->get(route('daily-operations.executed-services', ['format' => 'csv']))->assertNotFound();
        $this->actingAs($inactive)->get(route('daily-operations.executed-services', $filter))->assertForbidden();
    }

    public function test_sources_load_the_movement_ledger_once_per_document_batch(): void
    {
        ['client' => $client] = LogisticsBillingFixture::make();
        $date = LogisticsBillingFixture::MONTH.'-01';
        DB::enableQueryLog();
        try {
            $operations = iterator_to_array(app(BillingSources::class)->operations($client->id, $date, $date), false);
            $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn ($query) => str_contains($query, 'inventory_movements'));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertCount(34, $operations);
        $this->assertCount(2, $queries);
    }
}
