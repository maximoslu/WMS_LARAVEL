<?php

namespace Tests\Feature;

use App\Models\StockInventorySchedule;
use App\Models\StockInventorySession;
use App\Services\Stock\BlindStockCount;
use App\Services\Stock\PickingShortageCounts;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BlindInventoryFixture as Fixture;
use Tests\TestCase;

class PickingShortageCountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_published_source_contract_generates_one_count_for_the_exact_location_and_item(): void
    {
        if (DB::getDriverName() !== 'sqlite' || Schema::hasTable('guided_picking_shortages')) {
            $this->markTestSkipped('Usa un contrato aislado de picking en SQLite.');
        }

        $fixture = Fixture::make();
        $service = app(PickingShortageCounts::class);
        $this->assertSame(0, $service->generate());
        Schema::create('guided_picking_shortages', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('guided_picking_line_id')->unique();
            $table->string('reference')->unique();
            foreach (['client_id', 'warehouse_id', 'item_id', 'location_id', 'stock_pallet_id'] as $name) {
                $table->unsignedBigInteger($name)->nullable();
            }
            $table->unsignedInteger('missing_units');
            $table->timestamp('reconciled_at')->nullable();
        });
        $row = $fixture['scope'];
        DB::table('guided_picking_shortages')->insert([
            'guided_picking_line_id' => 1, 'reference' => 'PICK-SHORT-1', 'client_id' => $row['client_id'], 'warehouse_id' => $row['warehouse_id'],
            'item_id' => $fixture['item']->id, 'location_id' => $fixture['location']->id, 'stock_pallet_id' => $fixture['batch']->id, 'missing_units' => 8,
        ]);
        DB::table('guided_picking_shortages')->insert([
            'guided_picking_line_id' => 2, 'reference' => 'PICK-SHORT-2', 'client_id' => $row['client_id'], 'warehouse_id' => $row['warehouse_id'],
            'item_id' => $fixture['item']->id, 'location_id' => null, 'stock_pallet_id' => null, 'missing_units' => 1,
        ]);
        $this->assertSame(0, $service->generate());
        StockInventorySchedule::query()->create([
            'created_by' => $fixture['admin']->id, 'scope' => $row + ['abc' => 'A'], 'interval_days' => 7, 'next_date' => today(),
        ]);
        $this->assertSame(1, $service->generate());
        $this->assertSame(0, $service->generate());
        $session = StockInventorySession::query()->sole();
        $this->assertSame($fixture['batch']->id, $session->countLines()->sole()->stock_pallet_id);
        $this->assertSame('PICK-SHORT-1', $session->scope_filters['shortage_reference']);
        $this->assertDatabaseMissing('inventory_shortage_cursors', ['reference' => 'PICK-SHORT-2']);
        $this->assertSame(137, $fixture['batch']->fresh()->quantity_units);
        $route = route('stock.counts.reconcile-shortage', $session);
        $this->actingAs($fixture['counter'])->post($route, ['reason' => 'Conciliación'])->assertForbidden();
        $this->actingAs($fixture['admin'])->post($route, ['reason' => 'Conciliación'])->assertSessionHasErrors('count');
        app(BlindStockCount::class)->read($fixture['counter'], $session, $session->countLines()->sole(), Fixture::reading(1, 137));
        $this->assertNull(DB::table('guided_picking_shortages')->where('reference', 'PICK-SHORT-1')->value('reconciled_at'));
        $fixture['batch']->update(['quantity_units' => 0]);
        $this->post($route, ['reason' => 'Fotografía anterior'])->assertSessionHasErrors('count');
        $repeat = route('stock.counts.repeat-shortage', $session);
        $this->post($repeat, ['reason' => 'La partida cambió después del conteo'])->assertRedirect();
        $new = StockInventorySession::query()->latest('id')->firstOrFail();
        $this->assertSame($session->id, $new->scope_filters['shortage_replaces']);
        $this->assertSame(0, $new->countLines()->sole()->expected_units);
        $this->post($repeat, ['reason' => 'Reintento'])->assertRedirect(route('stock.counts.show', $new));
        $this->post($route, ['reason' => 'Parte sustituido'])->assertNotFound();
        $route = route('stock.counts.reconcile-shortage', $new);
        app(BlindStockCount::class)->read($fixture['counter'], $new, $new->countLines()->sole(), Fixture::reading(1, 0));
        $this->post($route, ['reason' => 'Conciliación autorizada'])->assertSessionHas('status');
        $this->assertNotNull(DB::table('guided_picking_shortages')->where('reference', 'PICK-SHORT-1')->value('reconciled_at'));
        $this->post($route, ['reason' => 'Reintento'])->assertSessionHas('status');
        $this->assertDatabaseCount('inventory_shortage_cursors', 1);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'picking_shortage_count_reconciled')->count());
        $this->assertNull(DB::table('guided_picking_shortages')->where('reference', 'PICK-SHORT-2')->value('reconciled_at'));
    }
}
