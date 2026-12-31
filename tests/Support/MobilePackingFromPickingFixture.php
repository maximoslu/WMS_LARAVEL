<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\GoodsDispatch;
use App\Models\GuidedPickingRun;
use App\Models\User;
use App\Services\Mobile\MobilePackingConfirmation;
use App\Services\Mobile\MobilePackingParcels;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Stock\PackingStation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MobilePackingFromPickingFixture
{
    private readonly MobilePickingLabFixture $picking;

    public function __construct(string $cohort, ?MobilePickingLabFixture $picking = null)
    {
        $this->picking = $picking ?? new MobilePickingLabFixture($cohort, multi: true, multiSuffix: 'PACK-MULTI');
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            $manifest = $this->picking->seed();
            $run = GuidedPickingRun::query()->findOrFail($manifest['pickingId']);
            $this->prepare($run);
            $this->picking->auditMulti($manifest['pickingMultiAuditSha256'], true);
            $snapshot = $this->picking->packingBaseline();
            $this->audit($snapshot, false);
            $job = $this->picking->packingJob();
            $parcels = $this->parcels(app(PackingStation::class)->decode($job->lines));
            $this->requireChecks(['packing.entrega_de_nueve_y_cuatro' => $parcels !== []]);

            return [
                'jobId' => (string) $job->id, 'clientId' => (string) $job->client_id, 'warehouseId' => (string) $job->warehouse_id,
                'reference' => $manifest['pickingOrderReference'], 'pickingId' => (string) $run->id,
                'packingMixedBaseline' => $snapshot,
                'parcels' => $parcels,
            ];
        }, 3);
    }

    private function prepare(GuidedPickingRun $run): void
    {
        $task = $run->task()->with('assignedTo')->firstOrFail();
        $operator = $task->assignedTo;
        $commands = app(TaskCommands::class);
        $family = 'fixture-packing-from-picking';
        $assignment = (string) Str::uuid();
        $commands->acquire($operator, $task->id, ['version' => $task->version, 'operation_key' => $assignment], $family);
        $this->execute($commands, $operator, $run, $assignment, $family, 'start');
        foreach ($run->lines()->orderBy('operational_task_step_id')->get() as $line) {
            $step = ['step_id' => $line->operational_task_step_id];
            $this->execute($commands, $operator, $run, $assignment, $family, 'start_step', $step);
            $this->execute($commands, $operator, $run, $assignment, $family, 'confirm_step', $step + ['observations' => [
                'article' => $line->plan['sku'], 'location' => $line->plan['location'], 'lot' => $line->plan['lot'],
                'quantity_units' => $line->planned_units,
            ]]);
        }
        $this->execute($commands, $operator, $run, $assignment, $family, 'close');
    }

    private function execute(TaskCommands $commands, User $operator, GuidedPickingRun $run, string $assignment, string $family, string $action, array $step = []): void
    {
        $commands->execute($operator, $run->operational_task_id, [
            'action' => $action, 'version' => $run->task()->value('version'),
            'operation_key' => (string) Str::uuid(), 'assignment_id' => $assignment,
        ] + $step, $family, guidedPickingConfirmation: $action === 'confirm_step');
    }

    private function parcels(array $plans): array
    {
        $first = $plans[0] ?? [];
        $second = $plans[1] ?? [];
        if (count($plans) !== 2 || ($first['quantity'] ?? null) !== 9 || ($second['quantity'] ?? null) !== 4) {
            return [];
        }

        return [
            ['contents' => [
                ['lineId' => (string) $first['line_id'], 'sku' => $first['sku'], 'quantityUnits' => 3],
                ['lineId' => (string) $second['line_id'], 'sku' => $second['sku'], 'quantityUnits' => 4],
            ]],
            ['contents' => [['lineId' => (string) $first['line_id'], 'sku' => $first['sku'], 'quantityUnits' => 6]]],
        ];
    }

    /** @param array<string, string> $expected */
    public function audit(array $expected, bool $consumerStarted): array
    {
        $job = $this->picking->packingJob();
        $packing = app(PackingStation::class);
        $parcels = DB::table('packing_parcels')->where('packing_job_id', $job->id)->orderBy('id')->get();
        $receipts = DB::table('mobile_operation_receipts')->where('operation', MobilePackingConfirmation::OPERATION)
            ->where('subject_id', $job->id)->get();
        $actual = $this->picking->packingBaseline();
        $plans = $this->parcels($packing->decode($job->lines));
        $checks = [
            'base.campos' => count($expected) === count($actual),
            'packing.entrega_de_nueve_y_cuatro' => $plans !== [],
            'packing.trabajo_unico' => DB::table('packing_jobs')->where('client_id', $job->client_id)->count() === 1,
            'expedicion.sin_albaranes' => ! GoodsDispatch::query()->where('client_id', $job->client_id)->exists(),
            'expedicion.sin_entrega' => $job->goods_dispatch_id === null && $job->handed_by === null && $job->handed_at === null,
        ];
        foreach ($actual as $key => $hash) {
            $checks['base.'.$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        if (! $consumerStarted) {
            $this->requireChecks($checks + [
                'packing.pendiente' => $job->state === 'pending',
                'packing.sin_bultos' => $parcels->isEmpty(),
                'packing.sin_cierre' => $receipts->isEmpty(),
                'packing.trece_pendientes' => array_sum($packing->remaining($job)) === 13,
            ]);

            return ['packingMixedRunPrepared' => true, 'packingMixedParcels' => 0];
        }

        $operator = User::query()->where('email', 'almacen@mobile-lab.test')->sole();
        $receipt = $receipts->first();
        $checks += [
            'packing.embalado' => $job->state === 'packed',
            'packing.operario' => (int) $job->packed_by === $operator->id,
            'packing.dos_bultos' => $parcels->count() === 2,
            'packing.etiquetas_distintas' => $parcels->pluck('code')->unique()->count() === 2,
            'packing.saldo_cero' => array_filter($packing->remaining($job)) === [],
            'cierre.unico' => $receipts->count() === 1,
            'cierre.operario' => $receipt !== null && (int) $receipt->actor_id === $operator->id,
            'cierre.ambito' => $receipt !== null && (int) $receipt->client_id === (int) $job->client_id
                && (int) $receipt->warehouse_id === (int) $job->warehouse_id,
            'cierre.correlacion' => $receipt !== null && $receipt->operation_key === $receipt->correlation_id,
            'cierre.fecha' => $job->packed_at !== null && (string) $receipt?->completed_at === (string) $job->packed_at,
            'cierre.auditoria' => $receipt !== null && $this->hasAudit($job, MobilePackingConfirmation::EVENT, $receipt->correlation_id, $operator),
        ];

        foreach ($plans as $index => $plan) {
            $parcel = $parcels->get($index);
            $field = 'bulto.'.($index + 1).'.';
            $checks[$field.'existe'] = $parcel !== null;
            if ($parcel === null) {
                continue;
            }

            $plannedContents = array_column($plan['contents'], 'quantityUnits', 'lineId');
            $actualContents = $packing->decode($parcel->contents);
            // The object keys may be reordered by the storage engine.
            ksort($plannedContents);
            ksort($actualContents);
            $checks += [
                $field.'contenido' => $actualContents === $plannedContents,
                $field.'etiqueta' => preg_match('/\APKG-[0-9A-F]{32}\z/', $parcel->code) === 1,
                $field.'operario' => (int) $parcel->user_id === $operator->id,
                $field.'vigente' => $parcel->voided_at === null,
                $field.'embalaje' => $parcel->packaging === 'box',
                $field.'peso' => (int) $parcel->weight_g === 1200,
                $field.'medidas' => [(int) $parcel->length_mm, (int) $parcel->width_mm, (int) $parcel->height_mm] === [300, 200, 150],
                $field.'auditoria' => $this->hasAudit($job, MobilePackingParcels::EVENT, $parcel->operation_key, $operator, (int) $parcel->id),
            ];
        }
        $this->requireChecks($checks);

        return [
            'packingMixedRunPrepared' => true, 'packingMixedParcels' => 2, 'packingMixedUnits' => 13,
            'packingMixedClosures' => 1, 'packingMixedStockMovements' => 0, 'packingMixedDispatches' => 0,
        ];
    }

    /** @param array<string, bool> $checks */
    private function requireChecks(array $checks): void
    {
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobilePackingMixedAuditException($failed);
        }
    }

    private function hasAudit(object $job, string $event, ?string $correlation, User $actor, ?int $parcelId = null): bool
    {
        return $correlation !== null && Str::isUuid($correlation)
            && DB::table('audit_logs')->where('event', $event)->where('source', 'mobile')
                ->where('client_id', $job->client_id)->where('metadata->packing_job_id', (int) $job->id)
                ->where('correlation_id', $correlation)->where('user_id', $actor->id)
                ->when($parcelId !== null, fn ($audit) => $audit->where('metadata->packing_parcel_id', $parcelId))
                ->count() === 1;
    }

    public function close(): array
    {
        $closed = $this->picking->close();

        return [
            'packingMixedScopesRetired' => $closed['pickingMultiScopesRetired'],
            'packingMixedClientArchived' => $closed['pickingMultiArchived'],
        ];
    }
}
