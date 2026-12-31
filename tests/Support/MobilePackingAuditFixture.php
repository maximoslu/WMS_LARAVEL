<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\AuditLog;
use App\Models\GoodsDispatch;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\User;
use App\Services\Mobile\MobilePackingConfirmation;
use App\Services\Mobile\MobilePackingParcels;
use App\Services\Stock\PackingStation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MobilePackingAuditFixture
{
    public const PRIVATE_REASON = 'Nota sintética reservada de reapertura Pack Audit';

    private const SHAPE = ['packaging' => 'box', 'weightGrams' => 1200, 'lengthMm' => 300, 'widthMm' => 200, 'heightMm' => 150];

    private const REOPEN = 'packing.reopened';

    private const EVENT_MAP = [
        self::REOPEN => 'packing_reopened',
        MobilePackingConfirmation::EVENT => 'packing_confirmed',
        MobilePackingParcels::EVENT => 'parcel_registered',
    ];

    private readonly MobilePickingLabFixture $primary;

    private readonly MobilePickingLabFixture $control;

    public function __construct(private readonly string $cohort)
    {
        $this->primary = new MobilePickingLabFixture($cohort, multi: true, multiSuffix: 'PACK-AUDIT');
        $this->control = new MobilePickingLabFixture($cohort, multi: true, multiSuffix: 'PACK-AUDIT-B');
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            $primary = (new MobilePackingFromPickingFixture($this->cohort, $this->primary))->seed();
            $control = (new MobilePackingFromPickingFixture($this->cohort, $this->control))->seed();
            $supervisor = $this->actor('administracion', lock: true);
            $operator = $this->actor('almacen', lock: true);
            $other = $this->actor('almacen2', lock: true);
            $this->prepare($primary, $operator, $supervisor);
            $this->prepare($control, $other, $supervisor);
            $this->retire($primary, $other);
            $this->retire($control, $supervisor);
            $this->retire($control, $operator);
            $baseline = $this->snapshot();
            $this->audit($baseline);

            return [
                'jobId' => $primary['jobId'], 'reference' => $primary['reference'], 'clientId' => $primary['clientId'],
                'warehouseId' => $primary['warehouseId'], 'otherJobId' => $control['jobId'],
                'events' => array_map(fn (string $event): string => self::EVENT_MAP[$event], self::orderedEvents()),
                'baseline' => $baseline,
            ];
        }, 3);
    }

    private function prepare(array $fixture, User $operator, User $supervisor): void
    {
        $id = (int) $fixture['jobId'];
        $parcels = app(MobilePackingParcels::class);
        foreach ($fixture['parcels'] as $parcel) {
            $contents = array_map(fn (array $line): array => [
                'lineId' => $line['lineId'], 'quantityUnits' => $line['quantityUnits'],
            ], $parcel['contents']);
            $parcels->store($operator, $id, self::SHAPE + ['contents' => $contents], (string) Str::uuid());
        }
        $confirmation = app(MobilePackingConfirmation::class);
        $context = $confirmation->context($operator, $id);
        $this->requireChecks([
            'semilla.packing_listo_para_confirmar' => is_string($context['precondition']) && $context['parcels'] === 2,
        ]);
        $confirmation->confirm($operator, $id, (string) Str::uuid(), $context['precondition']);
        app(PackingStation::class)->reopen($supervisor, $id, self::PRIVATE_REASON, (string) Str::uuid());
    }

    /** @param array<string, string> $expected */
    public function audit(array $expected): array
    {
        $current = $this->snapshot();
        $checks = ['base.campos' => count($expected) === count($current)];
        foreach ($current as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        $supervisor = $this->actor('administracion');
        $operator = $this->actor('almacen');
        $other = $this->actor('almacen2');
        foreach ([
            'principal' => [$this->primary, $operator, [$operator->id, $supervisor->id]],
            'control' => [$this->control, $other, [$other->id]],
        ] as $side => [$fixture, $worker, $visible]) {
            $job = $fixture->packingJob();
            $checks += $this->checkJob($side, $job, $worker, $supervisor, $visible);
        }
        $this->requireChecks($checks);

        return ['packingAuditJobs' => 2, 'packingAuditEvents' => 4, 'packingAuditControlEvents' => 4, 'packingAuditWrites' => 0];
    }

    /** @param list<int> $visible */
    private function checkJob(string $side, object $job, User $worker, User $supervisor, array $visible): array
    {
        $order = MerchandiseRequest::query()->findOrFail($job->merchandise_request_id);
        $events = AuditLog::query()->where('client_id', $job->client_id)->where('auditable_type', $order->getMorphClass())
            ->where('auditable_id', $order->id)->where('metadata->packing_job_id', (int) $job->id)
            ->whereIn('event', array_keys(self::EVENT_MAP))->orderByDesc('occurred_at')->orderByDesc('id')->get();
        $station = app(PackingStation::class);
        $parcels = $station->parcels((int) $job->id);
        $active = OperationalTaskScope::query()->where('client_id', $job->client_id)->where('warehouse_id', $job->warehouse_id)
            ->where('enabled', true)->orderBy('user_id')->pluck('user_id')->map(fn ($id): int => (int) $id)->all();
        sort($visible);
        $proof = DB::table('mobile_operation_receipts')->where('client_id', $job->client_id)->get();

        return [
            $side.'.ambito_exacto' => $active === $visible,
            $side.'.trabajo_reabierto' => $job->state === 'pending' && $job->packed_at === null && $job->packed_by === null,
            $side.'.eventos_canonicos' => $events->pluck('event')->all() === self::orderedEvents(),
            $side.'.fuentes' => $events->pluck('source')->all() === ['web', 'mobile', 'mobile', 'mobile'],
            $side.'.actores' => $events->pluck('user_id')->map(fn ($id): int => (int) $id)->all()
                === [$supervisor->id, $worker->id, $worker->id, $worker->id],
            $side.'.datos_privados_omitibles' => ($events->first()?->metadata['reason'] ?? null) === self::PRIVATE_REASON,
            $side.'.bultos_intactos' => count($parcels) === 2 && array_filter($station->remainingFromParcels($job, $parcels)) === [],
            $side.'.recibo_confirmacion' => $proof->count() === 1 && $proof->first()->operation === MobilePackingConfirmation::OPERATION
                && (int) $proof->first()->subject_id === (int) $job->id && $proof->first()->completed_at !== null,
            $side.'.sin_expedicion' => $job->goods_dispatch_id === null && $job->handed_at === null
                && ! GoodsDispatch::query()->where('client_id', $job->client_id)->exists(),
        ];
    }

    private static function orderedEvents(): array
    {
        return [self::REOPEN, MobilePackingConfirmation::EVENT, MobilePackingParcels::EVENT, MobilePackingParcels::EVENT];
    }

    private function retire(array $fixture, User $actor): void
    {
        OperationalTaskScope::query()->where('client_id', $fixture['clientId'])->where('warehouse_id', $fixture['warehouseId'])
            ->where('user_id', $actor->id)->sole()->update(['enabled' => false]);
    }

    /** @return array<string, string> */
    private function snapshot(): array
    {
        $snapshot = [];
        foreach (['principal' => $this->primary, 'control' => $this->control] as $side => $fixture) {
            $job = $fixture->packingJob();
            $rows = [
                'trabajo' => $job,
                'bultos' => DB::table('packing_parcels')->where('packing_job_id', $job->id)->orderBy('id')->get(),
                'ambitos' => DB::table('operational_task_scopes')->where('client_id', $job->client_id)->orderBy('id')->get(),
                'perfiles' => DB::table('packing_profiles')->where('client_id', $job->client_id)->orderBy('client_id')->orderBy('warehouse_id')->get(),
                'auditoria' => DB::table('audit_logs')->where('client_id', $job->client_id)->orderBy('id')->get(),
                'recibos_mobile' => DB::table('mobile_operation_receipts')->where('client_id', $job->client_id)->orderBy('operation_key')->get(),
                'control_destinatario' => DB::table('packing_recipient_checks')->where('client_id', $job->client_id)->orderBy('id')->get(),
                'manifiestos' => DB::table('dispatch_manifests')->where('client_id', $job->client_id)->orderBy('id')->get(),
            ];
            $hashes = $fixture->packingBaseline() + array_map(
                fn (mixed $value): string => hash('sha256', json_encode($value, JSON_THROW_ON_ERROR)),
                $rows,
            );
            foreach ($hashes as $name => $hash) {
                $snapshot[$side.'.'.$name] = $hash;
            }
        }

        return $snapshot;
    }

    /** @param array<string, bool> $checks */
    private function requireChecks(array $checks): void
    {
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobilePackingAuditFixtureException($failed);
        }
    }

    private function actor(string $name, bool $lock = false): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->where('active', true)
            ->when($lock, fn ($query) => $query->lockForUpdate())->sole();
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $primary = $this->primary->close();
            $control = $this->control->close();

            return [
                'packingAuditScopesRetired' => $primary['pickingMultiScopesRetired'] + $control['pickingMultiScopesRetired'],
                'packingAuditClientsArchived' => (int) $primary['pickingMultiArchived'] + (int) $control['pickingMultiArchived'],
            ];
        }, 3);
    }
}
