<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Location;
use App\Models\StockInventorySchedule;
use App\Models\StockInventorySession;
use App\Models\User;
use App\Services\Stock\BlindStockCount;
use App\Services\Stock\PickingShortageCounts;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class MobilePickingShortageReviewFixture
{
    private readonly MobilePickingLabFixture $primary;

    private readonly MobilePickingLabFixture $control;

    public function __construct(private readonly string $cohort)
    {
        $this->primary = new MobilePickingLabFixture($cohort, shortage: true, shortageSuffix: 'PICK-REVIEW');
        $this->control = new MobilePickingLabFixture($cohort, shortage: true, shortageSuffix: 'PICK-REVIEW-CONTROL');
    }

    public function seed(bool $reconcile = true): array
    {
        return DB::transaction(function () use ($reconcile): array {
            $primary = $this->primary->seed();
            $control = $this->control->seed();
            $shortage = $this->primary->reportShortage();
            $other = $this->control->reportShortage();
            $admin = $this->actor('administracion');
            $counter = $this->actor('almacen');
            $location = Location::query()->findOrFail($shortage->location_id);
            StockInventorySchedule::query()->create([
                'created_by' => $admin->id, 'scope' => [
                    'client_id' => (int) $shortage->client_id, 'warehouse_id' => (int) $shortage->warehouse_id,
                    'zone' => $location->zone, 'counter_id' => $counter->id, 'recounter_id' => $this->actor('almacen2')->id,
                ], 'interval_days' => 7, 'next_date' => today()->addDays(7), 'active' => true,
            ]);
            $review = app(PickingShortageCounts::class);
            if ($review->generate($shortage->reference) !== 1) {
                throw new RuntimeException('Falta el recuento ciego del expediente sintético.');
            }
            $sessionId = DB::table('inventory_shortage_cursors')->where('reference', $shortage->reference)->value('stock_inventory_session_id');
            $session = StockInventorySession::query()->findOrFail($sessionId);
            app(BlindStockCount::class)->read($counter, $session, $session->countLines()->sole(), [
                'version' => 1, 'round' => 1, 'physical' => $primary['pickingUnits'],
                'location' => $primary['pickingLocation'], 'item' => $primary['pickingSku'], 'lot' => $primary['pickingLot'],
            ]);
            if ($reconcile) {
                $review->reconcile($admin, $session, 'Cotejo sintético del expediente de faltante');
            }

            return [
                'reviewReference' => $shortage->reference, 'reviewClientId' => $primary['pickingClientId'],
                'reviewWarehouseId' => $primary['pickingWarehouseId'], 'reviewSku' => $primary['pickingSku'],
                'reviewLocation' => $primary['pickingLocation'], 'reviewPickedUnits' => $primary['pickingPickedUnits'],
                'reviewMissingUnits' => (int) $shortage->missing_units, 'reviewOrderReference' => $primary['pickingOrderReference'],
                'reviewOtherReference' => $other->reference, 'reviewOtherClientId' => $control['pickingClientId'],
                'reviewOtherWarehouseId' => $control['pickingWarehouseId'],
                'reviewAuditSha256' => $this->snapshot($reconcile ? 'reconciled' : 'count_closed'),
            ];
        }, 3);
    }

    public function audit(string $expected): array
    {
        if (! hash_equals($expected, $this->snapshot())) {
            throw new RuntimeException('La consulta modificó el expediente sintético, el recuento o su perímetro de stock.');
        }

        return ['pickingShortageReviewCases' => 2, 'pickingShortageReviewReconciled' => 1, 'pickingShortageReviewWrites' => 0];
    }

    public function close(): array
    {
        $clientId = DB::table('clients')->where('code', 'MOB-'.$this->cohort.'-PICK-REVIEW')->value('id');
        if ($clientId !== null) {
            StockInventorySchedule::query()->where('scope->client_id', (int) $clientId)->where('active', true)->update(['active' => false]);
        }
        $retired = 0;
        $failure = null;
        foreach ([$this->primary, $this->control] as $fixture) {
            try {
                $retired += $fixture->close()['pickingShortageScopesRetired'];
            } catch (Throwable $exception) {
                $failure ??= $exception;
            }
        }
        if ($failure !== null) {
            throw $failure;
        }

        return ['pickingShortageReviewScopesRetired' => $retired, 'pickingShortageReviewArchived' => true];
    }

    private function snapshot(string $state = 'reconciled'): string
    {
        return hash('sha256', $this->primary->reviewSnapshot($state).'|'.$this->control->reviewSnapshot('reported'));
    }

    private function actor(string $name): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->where('active', true)->sole();
    }
}
