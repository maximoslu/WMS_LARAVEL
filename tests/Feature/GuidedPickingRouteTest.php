<?php

namespace Tests\Feature;

use App\Models\GuidedPickingLine;
use App\Models\GuidedPickingRun;
use App\Models\InventoryMovement;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Services\Stock\GuidedPicking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\GuidedPickingRouteFixture;
use Tests\TestCase;

final class GuidedPickingRouteTest extends TestCase
{
    use RefreshDatabase;

    public function test_individual_picking_visits_fewer_locations_without_changing_the_reserved_goods(): void
    {
        [$before, $after, $locations] = $this->compare();

        $this->assertSame(['A-02', 'B-01', 'B-01', 'A-02', 'A-10', 'A-02'], $before->pluck('plan.location')->all());
        $this->assertSame(['A-02', 'A-02', 'A-02', 'A-10', 'B-01', 'B-01'], $after->pluck('plan.location')->all());
        $this->assertSame([5, 2, 0], $this->visitsAndChanges($before, $locations));
        $this->assertSame([3, 1, 0], $this->visitsAndChanges($after, $locations));

        $serial = $after->where('plan.sku', 'QA-RUTA-SER');
        $this->assertSame(['LOTE-A', 'LOTE-B'], $serial->pluck('plan.lot')->all());
        $this->assertSame([['QA-A-001'], ['QA-B-001']], $serial->pluck('plan.serials')->all());
        $this->assertStringStartsWith('WMS-', $after->firstWhere('plan.sku', 'QA-RUTA-PAL')['plan']['logistic_unit']);
    }

    public function test_individual_picking_does_not_invert_fifo_to_gather_other_articles(): void
    {
        [$before, $after] = $this->compare('fifo', reverseRotation: true);
        $this->assertSame(['B-01', 'A-02', 'B-01', 'A-02', 'A-10', 'A-02'], $before->pluck('plan.location')->all());
        $this->assertSame($before->all(), $after->all());
    }

    public function test_unreserved_steps_keep_their_position_when_grouping_would_add_a_zone_change(): void
    {
        [$before, $after] = $this->compare(shortage: true);
        $this->assertSame($before->get(2), $after->get(2));
        $this->assertNull($after->get(2)['stock_reservation_id']);
        $this->assertSame(1, $after->get(2)['planned_units']);
        $this->assertSame(['A-02', 'B-01', null, 'B-01', 'A-02', 'A-10', 'A-02'], $after->pluck('plan.location')->all());
    }

    private function compare(string $rotation = 'fefo', bool $reverseRotation = false, bool $shortage = false): array
    {
        $this->withoutVite();
        config(['wms.picking_laboratory' => true]);
        ['admin' => $admin, 'order' => $order, 'warehouse' => $warehouse, 'operator' => $operator,
            'locations' => $locations] = GuidedPickingRouteFixture::make($rotation, $reverseRotation, $shortage);
        $ledger = InventoryMovement::query()->count();
        $held = $this->reservationState();
        $physical = StockPallet::query()->orderBy('id')->pluck('quantity_units', 'id')->all();

        DB::beginTransaction();
        try {
            $run = app(GuidedPicking::class)->create($admin, $order->id, $warehouse->id, $operator->id, (string) Str::uuid());
            $before = $this->steps($run);
        } finally {
            DB::rollBack();
        }

        $form = ['order_id' => $order->id, 'warehouse_id' => $warehouse->id, 'operator_id' => $operator->id, 'operation_key' => (string) Str::uuid()];
        $this->actingAs($admin)->post(route('picking.store'), $form)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('picking.store'), $form)->assertRedirect()->assertSessionHasNoErrors();
        $run = GuidedPickingRun::query()->sole();
        $after = $this->steps($run);
        $identity = fn (Collection $steps) => $steps->sortBy('stock_reservation_id')->values()->all();
        $this->assertSame($identity($before), $identity($after));
        $this->assertSame($held, $this->reservationState());
        $this->assertSame($physical, StockPallet::query()->orderBy('id')->pluck('quantity_units', 'id')->all());
        $this->assertDatabaseCount('inventory_movements', $ledger);
        $this->assertSame($warehouse->id, (int) $run->task->warehouse_id);

        return [$before, $after, $locations];
    }

    private function steps(GuidedPickingRun $run): Collection
    {
        return $run->lines()->join('operational_task_steps as step', 'step.id', '=', 'guided_picking_lines.operational_task_step_id')
            ->orderBy('step.position')->get(['guided_picking_lines.*'])
            ->map(fn (GuidedPickingLine $line) => $line->only([
                'stock_reservation_id', 'stock_pallet_id', 'merchandise_request_line_id', 'planned_units', 'plan',
            ]));
    }

    private function reservationState(): array
    {
        return StockReservation::query()->orderBy('id')->get(['id', 'remaining_units', 'stock_pallet_id', 'logistic_unit_id', 'serials'])
            ->toArray();
    }

    private function visitsAndChanges(Collection $steps, Collection $locations): array
    {
        $visits = $steps->pluck('plan.location')->filter()->reduce(function (array $visits, string $code): array {
            if (end($visits) !== $code) {
                $visits[] = $code;
            }

            return $visits;
        }, []);
        $zoneChanges = 0;
        $warehouseChanges = 0;
        foreach (array_slice($visits, 1) as $index => $code) {
            $prior = $locations[$visits[$index]];
            $zoneChanges += (int) ($locations[$code]->zone !== $prior->zone);
            $warehouseChanges += (int) ($locations[$code]->warehouse_id !== $prior->warehouse_id);
        }

        return [count($visits), $zoneChanges, $warehouseChanges];
    }
}
