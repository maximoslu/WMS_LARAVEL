<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Jobs\EvaluateStockAlertsJob;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\MobileSession;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockInventorySchedule;
use App\Models\StockInventorySession;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobilePickingShortageReconciliation;
use App\Services\Stock\StockAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;

final class MobilePickingShortageReconciliationFixture
{
    public const REASON = 'Conciliación sintética con un recuento ciego vigente';

    private readonly MobilePickingLabFixture $primary;

    private readonly MobilePickingLabFixture $control;

    public function __construct(private readonly string $cohort)
    {
        $this->primary = new MobilePickingLabFixture($cohort, shortage: true, shortageSuffix: 'PICK-REVIEW');
        $this->control = new MobilePickingLabFixture($cohort, shortage: true, shortageSuffix: 'PICK-REVIEW-CONTROL');
    }

    public function queueName(): string
    {
        return 'mobile-picking-shortage-reconciliation-'.strtolower($this->cohort);
    }

    public function usesDedicatedQueue(): bool
    {
        return config('queue.default') === 'database'
            && config('queue.connections.database.connection') === config('database.default')
            && config('queue.connections.database.table') === 'jobs'
            && config('queue.connections.database.queue') === $this->queueName();
    }

    public function seed(): array
    {
        return Queue::fakeFor(fn (): array => DB::transaction(function (): array {
            $review = (new MobilePickingShortageReviewFixture($this->cohort))->seed(reconcile: false);
            $admin = $this->admin();
            $retired = OperationalTaskScope::query()->where('client_id', $review['reviewOtherClientId'])
                ->where('warehouse_id', $review['reviewOtherWarehouseId'])->where('user_id', $admin->id)
                ->where('enabled', true)->update(['enabled' => false]);
            $this->check($retired === 1, 'control.pareja_ajena');
            $peer = User::query()->create([
                'name' => 'Administración sintética de control del faltante', 'email' => $this->peerLogin(),
                'role_id' => $admin->role_id, 'active' => true, 'password' => $admin->getAuthPassword(), 'portal_permissions' => null,
            ]);
            OperationalTaskScope::query()->create([
                'user_id' => $peer->id, 'client_id' => $review['reviewClientId'], 'warehouse_id' => $review['reviewWarehouseId'],
                'enabled' => true,
            ]);
            $shortage = $this->shortage();
            [$count] = $this->count($shortage->reference);
            $baseline = $this->snapshot($shortage, $count);
            $this->audit($baseline, false);

            return [
                'reference' => $shortage->reference, 'clientId' => $review['reviewClientId'], 'warehouseId' => $review['reviewWarehouseId'],
                'countId' => $count->uuid, 'countClosedAt' => $count->completed_at->utc()->toIso8601ZuluString(),
                'reason' => self::REASON, 'adminLogin' => $admin->email, 'otherAdminLogin' => $peer->email, 'controlLogin' => 'almacen@mobile-lab.test',
                'otherReference' => $review['reviewOtherReference'], 'otherClientId' => $review['reviewOtherClientId'],
                'otherWarehouseId' => $review['reviewOtherWarehouseId'], 'queue' => $this->queueName(), 'baseline' => $baseline,
            ];
        }, 3), [EvaluateStockAlertsJob::class]);
    }

    public function audit(array $baseline, bool $written): array
    {
        $shortage = $this->shortage();
        [$count, $cursor] = $this->count($shortage->reference);
        $this->check($this->snapshot($shortage, $count) === $baseline, 'huella.recuento_reserva_stock_disponibilidad_y_control');
        $this->check($this->usesDedicatedQueue() && DB::table('jobs')->where('queue', $this->queueName())->doesntExist()
            && DB::table('failed_jobs')->where('queue', $this->queueName())->doesntExist(), 'cola.estanca');
        $this->check($count->status === StockInventorySession::STATUS_COMPLETED && $count->completed_at !== null
            && (int) $shortage->released_units === 0 && (int) $shortage->missing_units === 3, 'faltante.lectura_original');
        $this->check(($shortage->reconciled_at !== null) === $written && $cursor->result === ($written ? 'reconciled' : 'created'), 'faltante.estado');
        $events = AuditLog::query()->where('client_id', $shortage->client_id)->where('event', 'picking_shortage_count_reconciled')->get();
        $receipts = DB::table('mobile_operation_receipts')->where('client_id', $shortage->client_id)->get();
        $expected = (int) $written;
        $this->check($events->count() === $expected && $receipts->count() === $expected, 'acuses_y_eventos.exactos');
        if ($written) {
            $event = $events->sole();
            $receipt = $receipts->sole();
            $admin = $this->admin();
            $this->check($receipt->operation === MobilePickingShortageReconciliation::CAPABILITY
                && (int) $receipt->actor_id === $admin->id && (int) $receipt->subject_id === (int) $shortage->id
                && (int) $receipt->warehouse_id === (int) $shortage->warehouse_id && $receipt->completed_at !== null
                && Str::isUuid($receipt->operation_key) && $receipt->operation_key === $event->correlation_id
                && $receipt->correlation_id === $event->correlation_id, 'acuse.privado_canónico');
            $this->check($event->source === 'mobile' && $event->auditable_type === $count->getMorphClass()
                && (int) $event->auditable_id === $count->id && (int) $event->user_id === $admin->id
                && ($event->new_values['reference'] ?? null) === $shortage->reference
                && ($event->new_values['reason'] ?? null) === self::REASON && ($event->metadata['count_id'] ?? null) === $count->uuid
                && ($event->metadata['count_closed_at'] ?? null) === $count->completed_at->utc()->toIso8601ZuluString()
                && ($event->metadata['reconciled_at'] ?? null) === CarbonImmutable::parse($shortage->reconciled_at, 'UTC')->toIso8601ZuluString(),
                'acuse.fecha_estado_y_actor');
        }

        return [
            'pickingShortageReconciliations' => $expected, 'pickingShortageReconciliationReceipts' => $expected,
            'pickingShortageReconciliationState' => $cursor->result, 'pickingShortageReconciliationReservedUnits' => 9,
            'pickingShortageReconciliationNewMovements' => 0, 'pickingShortageReconciliationAvailabilityDelta' => 0,
        ];
    }

    private function snapshot(object $shortage, StockInventorySession $count): array
    {
        $run = $this->primary->run();
        $control = $this->control->run();
        $clients = [$run->task->client_id, $control->task->client_id];
        $reservation = $run->lines()->sole()->reservation;
        $batch = $reservation->batch;
        $availability = app(StockAvailability::class)->forBatches([$batch]);
        $this->check($batch->quantity_units === 9 && $reservation->remaining_units === 9
            && $availability[$batch->id]['available'] === 0, 'reserva.y_disponibilidad');
        $origin = (array) $shortage;
        unset($origin['reconciled_at']);

        return [
            'inventory' => $this->primary->cohortInventorySnapshot(),
            'availability' => $this->digest($availability),
            'count' => $this->digest([$count->getRawOriginal(), $count->countLines()->orderBy('id')->with('readings')->get()]),
            'shortage' => $this->digest($origin),
            'picking' => $this->digest([$run->getRawOriginal(), $run->task->getRawOriginal(), $run->lines()->get(),
                $run->task->events()->orderBy('id')->get(), $run->task->steps()->orderBy('id')->get()]),
            'scopes' => $this->digest(DB::table('operational_task_scopes')->whereIn('client_id', $clients)->orderBy('id')->get()),
            'dispatches' => $this->digest(DB::table('goods_dispatches')->whereIn('client_id', $clients)->orderBy('id')->get()),
            'packing' => $this->digest(DB::table('packing_jobs')->whereIn('client_id', $clients)->orderBy('id')->get()),
            'control' => $this->control->reviewSnapshot('reported'),
            'otherJobs' => $this->digest(DB::table('jobs')->where('queue', '<>', $this->queueName())->orderBy('id')->get()),
        ];
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $primary = $this->primary->run()->task;
            $control = $this->control->run()->task;
            $clients = [$primary->client_id, $control->client_id];
            $warehouses = [$primary->warehouse_id, $control->warehouse_id];
            $peer = User::query()->where('email', $this->peerLogin())->sole();
            $retired = OperationalTaskScope::query()->whereIn('client_id', $clients)->whereIn('warehouse_id', $warehouses)
                ->where('enabled', true)->update(['enabled' => false]);
            $schedule = StockInventorySchedule::query()->where('scope->client_id', $primary->client_id)
                ->where('scope->warehouse_id', $primary->warehouse_id)->where('active', true)->update(['active' => false]);
            $archived = Client::query()->whereIn('id', $clients)->where('active', true)->update(['active' => false]);
            $deactivated = Warehouse::query()->whereIn('id', $warehouses)->whereIn('client_id', $clients)->where('active', true)
                ->update(['active' => false]);
            MobileSession::query()->where('user_id', $peer->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $peer->update(['active' => false]);

            return [
                'pickingShortageReconciliationScopesRetired' => $retired, 'pickingShortageReconciliationClientsArchived' => $archived,
                'pickingShortageReconciliationWarehousesRetired' => $deactivated, 'pickingShortageReconciliationSchedulesRetired' => $schedule,
                'pickingShortageReconciliationPeerRetired' => ! $peer->active,
            ];
        }, 3);
    }

    private function shortage(): object
    {
        return DB::table('guided_picking_shortages')->where('order_id', $this->primary->run()->merchandise_request_id)->sole();
    }

    private function count(string $reference): array
    {
        $cursor = DB::table('inventory_shortage_cursors')->where('reference', $reference)->sole();

        return [StockInventorySession::query()->findOrFail($cursor->stock_inventory_session_id), $cursor];
    }

    private function admin(): User
    {
        return User::query()->where('email', 'administracion@mobile-lab.test')->where('active', true)
            ->whereHas('role', fn ($query) => $query->where('slug', Role::ADMINISTRACION))->sole();
    }

    private function peerLogin(): string
    {
        return 'picking-reconcile-'.strtolower($this->cohort).'@mobile-lab.test';
    }

    private function digest(mixed $value): string
    {
        return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR));
    }

    private function check(bool $valid, string $test): void
    {
        if (! $valid) {
            throw new RuntimeException('Controles de conciliación de faltante: '.$test);
        }
    }
}
