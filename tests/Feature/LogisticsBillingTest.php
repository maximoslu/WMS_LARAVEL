<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\InventoryMovement;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\DailyOperations\BillingAmounts;
use App\Services\DailyOperations\LogisticsBilling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\LogisticsBillingFixture;
use Tests\TestCase;

class LogisticsBillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_reconciles_real_sources_and_locks_the_reviewed_month(): void
    {
        $this->withoutVite();
        config(['app.locale' => 'es']);
        ['client' => $client, 'admin' => $admin, 'operator' => $operator, 'receipt' => $receipt] = LogisticsBillingFixture::make();
        $month = LogisticsBillingFixture::MONTH;
        $filter = ['client_id' => $client->id, 'month' => $month];
        $inventory = StockPallet::query()->sum('quantity_units');
        $movements = InventoryMovement::query()->count();

        $this->actingAs($operator)->get(route('logistics-billing.index', $filter))->assertForbidden();
        $scopedAdmin = User::factory()->for(Client::factory())->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->firstOrFail())->create();
        $this->actingAs($scopedAdmin)->get(route('logistics-billing.index', $filter))->assertNotFound();
        $this->postJson(route('logistics-billing.refresh'), $filter)->assertNotFound();

        $this->actingAs($admin)->post(route('logistics-billing.refresh'), $filter)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('logistics-billing.refresh'), $filter)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('billing_periods', 1);
        $this->assertDatabaseCount('billing_operations', 33);
        $billing = app(LogisticsBilling::class);
        $draft = $billing->preview($client, $month.'-01');
        $this->assertSame(33, $draft['issues']);
        $this->assertSame(0, $draft['total']);
        $this->get(route('logistics-billing.index', $filter))->assertOk()->assertSee('Sin tarifa vigente')->assertSee($receipt->receipt_number);
        $this->postJson(route('logistics-billing.close'), $filter + ['review_key' => $draft['review_key'], 'review_note' => 'Faltan tarifas.'])
            ->assertUnprocessable();

        $this->post(route('logistics-billing.services'), $filter + ['code' => 'REETIQUETADO', 'name' => 'Reetiquetado', 'unit' => 'hour'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $defaults = ['valid_from' => $month.'-01', 'minimum' => '0', 'round_step' => '0,001', 'surcharge' => '0'];
        foreach (LogisticsBillingFixture::rates() as $code => $rate) {
            $service = DB::table('billing_services')->where('code', $code)->firstOrFail();
            $this->post(route('logistics-billing.rates'), $filter + ['service_id' => $service->id] + $rate + $defaults)
                ->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->postJson(route('logistics-billing.close'), $filter + ['review_key' => $draft['review_key'], 'review_note' => 'Importes cambiados.'])
            ->assertUnprocessable();
        $extra = $filter + [
            'service_id' => $service->id, 'performed_on' => '2026-11-19', 'operation_key' => (string) Str::uuid(),
            'reference' => 'PARTE-ATLAS-007', 'evidence' => 'Parte de reetiquetado revisado.', 'quantity' => '1,25',
        ];
        $this->post(route('logistics-billing.extras'), $extra)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('logistics-billing.extras'), $extra)->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson(route('logistics-billing.extras'), ['quantity' => '2'] + $extra)->assertConflict();
        $this->post(route('logistics-billing.refresh'), $filter)->assertRedirect()->assertSessionHasNoErrors();

        $draft = $billing->preview($client, $month.'-01');
        $this->assertSame(34, count($draft['rows']));
        $this->assertSame(30, $draft['verified_days']);
        $this->assertSame([], $draft['missing_days']);
        $this->assertSame(0, $draft['issues']);
        $this->assertSame(13949, $draft['total']);
        $this->assertSame(['Recepción' => 2000, 'Almacenaje' => 6600, 'Preparación' => 1575, 'Reetiquetado' => 3094, 'Expedición y transporte' => 680],
            collect($draft['rows'])->groupBy('service')->map(fn ($rows) => $rows->sum('cents'))->all());
        $review = $filter + ['review_key' => $draft['review_key'], 'review_note' => 'Recepción, ocupación, preparación, expedición y parte cotejados.'];
        $this->get(route('logistics-billing.export', $filter))->assertConflict();
        $this->post(route('logistics-billing.close'), $review)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('logistics-billing.close'), $review)->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson(route('logistics-billing.refresh'), $filter)->assertConflict();
        $this->assertSame(1, AuditLog::query()->where('event', 'billing.period_closed')->count());
        $this->assertSame(1, AuditLog::query()->where('event', 'billing.extra_added')->count());

        $future = DB::table('billing_services')->where('code', 'DISPATCH')->value('id');
        $this->post(route('logistics-billing.rates'), $filter + ['service_id' => $future, 'unit' => 'parcel', 'price' => '9', 'valid_from' => '2026-12-01'] + $defaults)
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('logistics-billing.rates'), $filter + ['service_id' => $future, 'unit' => 'parcel', 'price' => '19', 'valid_from' => '2026-11-25'] + $defaults)
            ->assertRedirect()->assertSessionHasNoErrors();
        $closed = $billing->preview($client, $month.'-01');
        $this->assertTrue($closed['closed']);
        $this->assertSame(13949, $closed['total']);
        $this->assertSame($draft['rows'], $closed['rows']);
        $csv = $this->get(route('logistics-billing.export', $filter))->assertOk()->streamedContent();
        $this->assertStringContainsString('139,49', $csv);
        $this->assertStringContainsString('PARTE-ATLAS-007', $csv);
        $this->get(route('logistics-billing.index', $filter))->assertOk()->assertSee('Preliquidación consolidada')->assertSee('139,49');
        $this->assertEquals($inventory, StockPallet::query()->sum('quantity_units'));
        $this->assertDatabaseCount('inventory_movements', $movements);
    }

    public function test_monetary_rounding_uses_integer_quantity_and_applies_surcharge_before_cent_rounding(): void
    {
        $rate = (object) ['price_ticks' => 187500, 'minimum_milli' => 1500, 'step_milli' => 500, 'surcharge_bps' => 1000];
        $this->assertSame(['quantity' => 1500, 'cents' => 3094], BillingAmounts::charge(1250, $rate));
        $rate = (object) ['price_ticks' => 5, 'minimum_milli' => 0, 'step_milli' => 1, 'surcharge_bps' => 0];
        $this->assertSame(0, BillingAmounts::charge(9999, $rate)['cents']);
        $this->assertSame(1, BillingAmounts::charge(10000, $rate)['cents']);
        $this->assertSame(12456, BillingAmounts::parse('1,2456', 4, 'price'));
    }
}
