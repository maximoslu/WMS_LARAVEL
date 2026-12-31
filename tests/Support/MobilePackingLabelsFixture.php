<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\GoodsDispatch;
use App\Models\OperationalTaskScope;
use App\Models\User;
use App\Services\Stock\PackingStation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MobilePackingLabelsFixture
{
    private const BOX = ['packaging' => 'box', 'weight_g' => 1200, 'length_mm' => 300, 'width_mm' => 200, 'height_mm' => 150];

    private const ENVELOPE = ['packaging' => 'envelope', 'weight_g' => 210, 'length_mm' => 250, 'width_mm' => 170, 'height_mm' => 22];

    private readonly MobilePickingLabFixture $primary;

    private readonly MobilePickingLabFixture $control;

    public function __construct(private readonly string $cohort)
    {
        $this->primary = new MobilePickingLabFixture($cohort, multi: true, multiSuffix: 'PACK-LABEL');
        $this->control = new MobilePickingLabFixture($cohort, multi: true, multiSuffix: 'PACK-LABEL-B');
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            $primary = (new MobilePackingFromPickingFixture($this->cohort, $this->primary))->seed();
            $control = (new MobilePackingFromPickingFixture($this->cohort, $this->control))->seed();
            $owner = $this->actor('almacen');
            $other = $this->actor('almacen2');
            $job = (int) $primary['jobId'];
            $controlJob = (int) $control['jobId'];
            $firstLine = $primary['parcels'][1]['contents'][0]['lineId'];
            $station = app(PackingStation::class);
            $voided = $this->addParcel($station, $owner, $job, self::BOX, [$firstLine => 1]);
            $station->voidParcel($owner, $job, (int) $voided->id);
            $box = $this->addParcel($station, $owner, $job, self::BOX, array_column($primary['parcels'][0]['contents'], 'quantityUnits', 'lineId'));
            $envelope = $this->addParcel($station, $owner, $job, self::ENVELOPE, [$firstLine => 6]);
            $station->advance($owner, $job, 'confirm');

            $controlPlan = array_column($station->decode($this->control->packingJob()->lines), 'quantity', 'line_id');
            $outside = $this->addParcel($station, $other, $controlJob, self::BOX, $controlPlan);
            $station->advance($other, $controlJob, 'confirm');
            // Remove the initial symmetric picking grants so both negative requests have a live, different pair.
            $this->isolate($primary, $other);
            $this->isolate($control, $owner);
            $baseline = $this->snapshot();
            $this->audit($baseline);

            return [
                'jobId' => $primary['jobId'], 'reference' => $primary['reference'], 'clientId' => $primary['clientId'],
                'warehouseId' => $primary['warehouseId'], 'otherJobId' => $control['jobId'], 'otherReference' => $control['reference'],
                'voidedCode' => $voided->code, 'voidedParcelId' => (string) $voided->id,
                'otherParcelId' => (string) $outside->id, 'labels' => [
                    $this->label($box, self::BOX, 7),
                    $this->label($envelope, self::ENVELOPE, 6),
                ],
                'baseline' => $baseline,
            ];
        }, 3);
    }

    private function addParcel(PackingStation $station, User $actor, int $jobId, array $measurements, array $contents): object
    {
        $code = $station->add($actor, $jobId, $measurements, $contents, (string) Str::uuid(), null);

        return DB::table('packing_parcels')->where('packing_job_id', $jobId)->where('code', $code)->sole();
    }

    private function label(object $record, array $measures, int $units): array
    {
        return [
            'id' => (string) $record->id, 'code' => $record->code, 'packaging' => $measures['packaging'],
            'packagingLabel' => PackingStation::PACKAGING[$measures['packaging']], 'units' => $units,
            'weightGrams' => $measures['weight_g'], 'lengthMm' => $measures['length_mm'],
            'widthMm' => $measures['width_mm'], 'heightMm' => $measures['height_mm'],
        ];
    }

    private function isolate(array $fixture, User $foreignOperator): void
    {
        OperationalTaskScope::query()->where('client_id', $fixture['clientId'])->where('warehouse_id', $fixture['warehouseId'])
            ->where('user_id', $foreignOperator->id)->sole()->update(['enabled' => false]);
    }

    private function actor(string $name): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->where('active', true)->sole();
    }

    /** @param array<string, string> $expected */
    public function audit(array $expected): array
    {
        $station = app(PackingStation::class);
        $current = $this->snapshot();
        $checks = ['base.campos' => count($expected) === count($current)];
        foreach ($current as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        foreach (['titular' => [$this->primary, 2, 1, 'almacen'], 'control' => [$this->control, 1, 0, 'almacen2']] as $side => [$fixture, $active, $voided, $actor]) {
            $job = $fixture->packingJob();
            $parcels = DB::table('packing_parcels')->where('packing_job_id', $job->id)->get();
            $checks += [
                $side.'.embalado' => $job->state === 'packed' && $job->packed_at !== null && (int) $job->packed_by === $this->actor($actor)->id,
                $side.'.saldo' => array_filter($station->remaining($job)) === [],
                $side.'.bultos_activos' => $parcels->whereNull('voided_at')->count() === $active,
                $side.'.bultos_anulados' => $parcels->whereNotNull('voided_at')->count() === $voided,
                $side.'.codigos' => $parcels->pluck('code')->unique()->count() === $active + $voided
                    && $parcels->every(fn (object $parcel): bool => preg_match('/\APKG-[0-9A-F]{32}\z/', $parcel->code) === 1),
                $side.'.expedicion' => $job->handed_at === null && $job->handed_by === null && $job->goods_dispatch_id === null
                    && ! GoodsDispatch::query()->where('client_id', $job->client_id)->exists(),
            ];
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobilePackingLabelsAuditException($failed);
        }

        return ['packingLabelsJobs' => 2, 'packingLabelsActive' => 2, 'packingLabelsVoided' => 1, 'packingLabelsWrites' => 0];
    }

    private function snapshot(): array
    {
        $snapshot = [];
        foreach (['titular' => $this->primary, 'control' => $this->control] as $side => $fixture) {
            $job = $fixture->packingJob();
            $rows = [
                'trabajo' => $job,
                'bultos' => DB::table('packing_parcels')->where('packing_job_id', $job->id)->orderBy('id')->get(),
                'ambitos' => DB::table('operational_task_scopes')->where('client_id', $job->client_id)->orderBy('id')->get(),
                'perfil' => DB::table('packing_profiles')->where('client_id', $job->client_id)
                    ->orderBy('packing_profiles.client_id')->orderBy('packing_profiles.warehouse_id')->get(),
                'auditoria' => DB::table('audit_logs')->where('client_id', $job->client_id)->orderBy('id')->get(),
                'recibos_mobile' => DB::table('mobile_operation_receipts')->where('client_id', $job->client_id)
                    ->orderBy('mobile_operation_receipts.operation_key')->get(),
            ];
            $hashes = $fixture->packingBaseline() + array_map(
                fn (mixed $value): string => hash('sha256', json_encode($value, JSON_THROW_ON_ERROR)),
                $rows,
            );
            foreach ($hashes as $key => $hash) {
                $snapshot[$side.'.'.$key] = $hash;
            }
        }

        return $snapshot;
    }

    /** @return array{object, object} */
    public function jobs(): array
    {
        return [$this->primary->packingJob(), $this->control->packingJob()];
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $primary = $this->primary->close();
            $control = $this->control->close();

            return [
                'packingLabelsScopesRetired' => $primary['pickingMultiScopesRetired'] + $control['pickingMultiScopesRetired'],
                'packingLabelsClientsArchived' => (int) $primary['pickingMultiArchived'] + (int) $control['pickingMultiArchived'],
            ];
        }, 3);
    }
}
