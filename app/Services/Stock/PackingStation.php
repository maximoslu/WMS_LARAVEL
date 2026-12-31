<?php

namespace App\Services\Stock;

use App\Models\AuditLog;
use App\Models\GoodsDispatch;
use App\Models\GuidedPickingRun;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\OperationalTasks\TaskAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PackingStation
{
    public const PACKAGING = ['box' => 'Caja', 'envelope' => 'Sobre', 'pallet' => 'Palé', 'other' => 'Otro embalaje'];

    private const LABEL_FIELDS = ['id', 'code', 'packaging', 'weight_g', 'length_mm', 'width_mm', 'height_mm', 'contents'];

    public function __construct(private readonly TaskAccess $access) {}

    public function acceptPicking(array $handoff): void
    {
        if ($handoff['quantities'] === []) {
            return;
        }

        DB::transaction(function () use ($handoff): void {
            $order = MerchandiseRequest::query()->lockForUpdate()->findOrFail($handoff['order_id']);
            abort_unless((int) $order->client_id === $handoff['client_id'], 409);
            $warehouse = $handoff['warehouse_id'];
            if ($this->profile($handoff['client_id'], $warehouse, true)?->enabled) {
                $this->enqueue($order, $warehouse, $handoff['preparation_uuid'], $handoff['quantities']);
            }
        }, 3);
    }

    /** The caller supplies a completed preparation and actual positive quantities by order line. */
    public function enqueue(MerchandiseRequest $order, int $warehouse, string $key, array $quantities): int
    {
        abort_unless(Str::isUuid($key) && $quantities !== [], 422);
        ksort($quantities);

        return DB::transaction(function () use ($order, $warehouse, $key, $quantities): int {
            $order = MerchandiseRequest::query()->lockForUpdate()->findOrFail($order->id);
            $client = (int) $order->client_id;
            $existing = DB::table('packing_jobs')->where('preparation_key', strtolower($key))->sharedLock()->first();
            if ($existing) {
                $values = array_column($this->decode($existing->lines), 'quantity', 'line_id');
                abort_unless((int) $existing->merchandise_request_id === $order->id
                    && (int) $existing->warehouse_id === $warehouse && $values === $quantities, 409);

                return (int) $existing->id;
            }
            abort_unless($this->access->compatibleWarehouse($client, $warehouse), 404);
            $profile = $this->profile($client, $warehouse, true);
            abort_unless($profile?->enabled, 409, 'El packing no está habilitado para este ámbito.');
            abort_unless(in_array($order->status, [MerchandiseRequest::STATUS_PREPARING, MerchandiseRequest::STATUS_PENDING,
                MerchandiseRequest::STATUS_PARTIALLY_FULFILLED], true), 409, 'El pedido no admite un nuevo packing.');
            $lines = $order->lines()->with('item')->whereKey(array_keys($quantities))->orderBy('id')->get();
            abort_unless($lines->count() === count($quantities), 422, 'Hay líneas ajenas al pedido.');
            $snapshot = $lines->map(function ($line) use ($quantities): array {
                $quantity = $quantities[$line->id];
                abort_unless(is_int($quantity) && $quantity > 0 && $line->item !== null, 422);

                return ['line_id' => $line->id, 'item_id' => $line->item_id, 'sku' => $line->item->sku,
                    'description' => $line->item->description, 'lot' => $line->lot, 'quantity' => $quantity];
            })->all();

            return DB::table('packing_jobs')->insertGetId([
                'merchandise_request_id' => $order->id, 'client_id' => $client, 'warehouse_id' => $warehouse,
                'preparation_key' => strtolower($key), 'lines' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                'instructions' => $profile->instructions, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }, 3);
    }

    public function profile(int $client, int $warehouse, bool $lock = false): ?object
    {
        return DB::table('packing_profiles')->where('client_id', $client)->where('warehouse_id', $warehouse)
            ->when($lock, fn ($query) => $query->sharedLock())->first();
    }

    public function job(User $user, int $id, bool $lock = false): object
    {
        $actor = $this->access->actor($user);
        $job = DB::table('packing_jobs')->where('id', $id)->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
        abort_unless($this->access->allows($actor, (int) $job->client_id, (int) $job->warehouse_id, $lock), 404);

        return $job;
    }

    public function guidedPreparation(object $job, bool $currentRead = false): ?GuidedPickingRun
    {
        return GuidedPickingRun::query()->where('preparation_uuid', $job->preparation_key)
            ->where('merchandise_request_id', $job->merchandise_request_id)
            ->whereHas('task', fn ($query) => $query->where('client_id', $job->client_id)->where('warehouse_id', $job->warehouse_id))
            ->whereNotNull('handed_off_at')->whereNull('cancelled_at')
            ->when($currentRead, fn ($query) => $query->lockForUpdate())->first();
    }

    public function parcels(int $job, bool $currentRead = false): array
    {
        // A writer holding the job lock needs the latest committed parcels, even if its transaction already read the actor.
        return $this->activeParcels($job)->when($currentRead, fn ($query) => $query->sharedLock())
            ->orderBy('id')->get([...self::LABEL_FIELDS, 'evidence_mime'])->all();
    }

    public function parcelForLabel(int $job, int $parcel, bool $currentRead = false): object
    {
        return $this->activeParcels($job)->where('id', $parcel)
            ->when($currentRead, fn (Builder $query) => $query->sharedLock())->firstOrFail(self::LABEL_FIELDS);
    }

    public function parcelLabels(int $job, int $page, int $limit, ?string $code = null): Paginator
    {
        return $this->activeParcels($job)->when($code !== null, fn (Builder $query) => $query->where('code', $code))
            ->orderBy('id')->simplePaginate($limit, self::LABEL_FIELDS, page: $page);
    }

    private function activeParcels(int $job): Builder
    {
        return DB::table('packing_parcels')->where('packing_job_id', $job)->whereNull('voided_at');
    }

    public function remaining(object $job, bool $currentRead = false): array
    {
        return $this->remainingFromParcels($job, $this->parcels($job->id, $currentRead));
    }

    public function remainingFromParcels(object $job, array $parcels): array
    {
        $remaining = array_column($this->decode($job->lines), 'quantity', 'line_id');
        foreach ($parcels as $parcel) {
            foreach ($this->decode($parcel->contents) as $id => $quantity) {
                $remaining[$id] -= $quantity;
            }
        }

        return $remaining;
    }

    public function add(User $actor, int $id, array $measurements, array $contents, string $key, ?array $evidence): string
    {
        $contents = array_filter(array_map('intval', $contents));
        ksort($contents);
        $key = strtolower($key);
        $hash = hash('sha256', json_encode([Arr::sortRecursive($measurements), $contents, $evidence], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $id, $measurements, $contents, $key, $evidence, $hash): string {
            $job = $this->job($actor, $id, true);
            $existing = DB::table('packing_parcels')->where('operation_key', $key)->sharedLock()->first();
            if ($existing) {
                abort_unless((int) $existing->packing_job_id === $id && (int) $existing->user_id === $actor->id
                    && $existing->voided_at === null && hash_equals($existing->fingerprint, $hash), 409);

                return $existing->code;
            }
            $this->assertWritable($job);
            abort_unless($job->state === 'pending', 409, 'El packing ya está confirmado.');
            $remaining = $this->remaining($job, currentRead: true);
            if ($contents === [] || collect($contents)->contains(fn ($qty, $line) => $qty < 1 || $qty > ($remaining[$line] ?? 0))) {
                throw ValidationException::withMessages(['contents' => 'Indica artículos del pedido y cantidades que aún queden por embalar.']);
            }
            $code = 'PKG-'.strtoupper(str_replace('-', '', (string) Str::uuid()));
            DB::table('packing_parcels')->insert($measurements + [
                'packing_job_id' => $id, 'user_id' => $actor->id, 'operation_key' => $key, 'fingerprint' => $hash,
                'code' => $code, 'contents' => json_encode($contents, JSON_THROW_ON_ERROR),
                'evidence_mime' => $evidence['mime'] ?? null, 'evidence' => $evidence['data'] ?? null, 'created_at' => now(),
            ]);

            return $code;
        }, 3);
    }

    public function advance(User $actor, int $id, string $action, ?int $dispatch = null): void
    {
        abort_unless(in_array($action, ['confirm', 'handoff'], true), 422);
        DB::transaction(function () use ($actor, $id, $action, $dispatch): void {
            $job = $this->job($actor, $id, true);
            $confirmation = $action === 'confirm';
            if (($job->state === 'handed' && ($confirmation || $dispatch === null || (int) $job->goods_dispatch_id === $dispatch))
                || ($confirmation && $job->state === 'packed')) {
                return;
            }
            $this->assertWritable($job);
            if ($confirmation) {
                $parcels = $this->parcels($id, currentRead: true);
                if ($parcels === [] || array_filter($this->remainingFromParcels($job, $parcels)) !== []) {
                    throw ValidationException::withMessages(['packing' => 'Embala todas las unidades verificadas antes de confirmar.']);
                }
                $changes = ['state' => 'packed', 'packed_by' => $actor->id, 'packed_at' => now()];
            } else {
                abort_unless(in_array($job->state, ['packed', 'handed'], true), 409, 'Confirma el packing antes de entregar a expedición.');
                abort_unless($job->goods_dispatch_id === null, 409, 'Los bultos ya tienen otro albarán.');
                app(PackingRecipientChecks::class)->guardHandoff($job);
                $guidedDispatch = $this->guidedPreparation($job)?->goods_dispatch_id;
                if ($guidedDispatch !== null) {
                    abort_unless($dispatch === null || $dispatch === (int) $guidedDispatch, 409, 'El albarán debe corresponder al comprobante de picking.');
                    $dispatch = (int) $guidedDispatch;
                }
                if ($dispatch !== null) {
                    $this->bindDispatch($job, $dispatch);
                }
                $changes = ['state' => 'handed', 'handed_by' => $job->handed_by ?? $actor->id,
                    'handed_at' => $job->handed_at ?? now(), 'goods_dispatch_id' => $dispatch];
            }
            DB::table('packing_jobs')->where('id', $id)->update($changes + ['updated_at' => now()]);
        }, 3);
    }

    public function reopen(User $actor, int $id, string $reason, string $key, string $source = 'web'): void
    {
        abort_unless($this->access->actor($actor)->canAccessRole(Role::ADMINISTRACION), 403);
        DB::transaction(function () use ($actor, $id, $reason, $key, $source): void {
            $job = $this->job($actor, $id, true);
            $order = MerchandiseRequest::query()->findOrFail($job->merchandise_request_id);
            $record = AuditLog::query()->where('event', 'packing.reopened')->where('auditable_type', $order->getMorphClass())
                ->where('auditable_id', $order->id)->where('correlation_id', $key)->lockForUpdate()->first();
            if ($record !== null) {
                abort_unless((int) $record->user_id === $actor->id && (int) $record->metadata['packing_job_id'] === $id
                    && $record->metadata['reason'] === $reason, 409);

                return;
            }

            $this->assertWritable($job);
            abort_unless($job->state === 'packed', 409, 'Solo se puede corregir el packing confirmado antes de entregarlo.');
            DB::table('packing_jobs')->where('id', $id)->update([
                'state' => 'pending', 'packed_by' => null, 'packed_at' => null, 'updated_at' => now(),
            ]);
            app(AuditLogService::class)->record(
                'packing.reopened', 'packing', 'Packing reabierto para corrección antes de la entrega.',
                auditable: $order, user: $actor,
                oldValues: ['state' => 'packed', 'packed_by' => $job->packed_by, 'packed_at' => $job->packed_at],
                newValues: ['state' => 'pending'], metadata: ['packing_job_id' => $id, 'reason' => $reason],
                correlationId: $key, source: $source,
            );
        }, 3);
    }

    public function voidParcel(User $actor, int $id, int $parcel): void
    {
        DB::transaction(function () use ($actor, $id, $parcel): void {
            $job = $this->job($actor, $id, true);
            $this->assertWritable($job);
            abort_unless($job->state === 'pending', 409, 'El packing ya está confirmado.');
            $row = DB::table('packing_parcels')->where('packing_job_id', $id)->where('id', $parcel);
            $row->firstOrFail();
            $row->whereNull('voided_at')->update(['voided_by' => $actor->id, 'voided_at' => now()]);
        }, 3);
    }

    /** Read-only handoff. No dispatch or inventory mutation. */
    public function handoffParcel(string $code, int $client, int $warehouse): ?array
    {
        $code = strtoupper(trim($code));
        if (! preg_match('/^PKG-[0-9A-F]{32}$/D', $code)) {
            return null;
        }
        $parcel = DB::table('packing_parcels as p')->join('packing_jobs as j', 'j.id', '=', 'p.packing_job_id')
            ->where('p.code', $code)->whereNull('p.voided_at')->where('j.client_id', $client)->where('j.warehouse_id', $warehouse)->where('j.state', 'handed')
            ->first(['p.id', 'p.code', 'p.packaging', 'p.weight_g', 'p.length_mm', 'p.width_mm', 'p.height_mm',
                'p.contents', 'j.merchandise_request_id', 'j.warehouse_id', 'j.client_id', 'j.handed_at', 'j.goods_dispatch_id']);

        return $parcel ? (array) $parcel + ['quantity_units' => array_sum($this->decode($parcel->contents))] : null;
    }

    public function handoffParcelsForDispatch(int $dispatch, int $client, int $warehouse): array
    {
        return DB::table('packing_parcels as p')->join('packing_jobs as j', 'j.id', '=', 'p.packing_job_id')
            ->join('goods_dispatches as d', 'd.id', '=', 'j.goods_dispatch_id')->where('d.id', $dispatch)
            ->where('j.client_id', $client)->where('j.warehouse_id', $warehouse)->where('j.state', 'handed')->whereNull('p.voided_at')
            ->whereColumn('d.client_id', 'j.client_id')->whereColumn('d.merchandise_request_id', 'j.merchandise_request_id')
            ->where('d.status', '<>', GoodsDispatch::STATUS_CANCELLED)
            ->orderBy('p.id')->get(['p.id', 'p.code', 'p.contents'])->map(fn ($row) => [
                'id' => (int) $row->id, 'code' => $row->code, 'quantity_units' => array_sum($this->decode($row->contents)),
            ])->all();
    }

    private function bindDispatch(object $job, int $dispatch): void
    {
        GoodsDispatch::query()->whereKey($dispatch)->where('client_id', $job->client_id)
            ->where('merchandise_request_id', $job->merchandise_request_id)->whereIn('status', [GoodsDispatch::STATUS_DRAFT, GoodsDispatch::STATUS_PREPARING])
            ->lockForUpdate()->firstOrFail();
        abort_if(DB::table('packing_jobs')->where('goods_dispatch_id', $dispatch)->where('warehouse_id', '<>', $job->warehouse_id)
            ->sharedLock()->first(), 409, 'El albarán ya está vinculado a otra nave.');
    }

    public function decode(string $value): array
    {
        return json_decode($value, true, flags: JSON_THROW_ON_ERROR);
    }

    public function assertWritable(object $job, bool $currentRead = true): void
    {
        abort_unless($this->profile((int) $job->client_id, (int) $job->warehouse_id, $currentRead)?->enabled,
            409, 'El packing no está habilitado para este ámbito.');
        $status = MerchandiseRequest::query()->whereKey($job->merchandise_request_id)->where('client_id', $job->client_id)
            ->when($currentRead, fn ($query) => $query->sharedLock())->value('status');
        abort_unless(in_array($status, [MerchandiseRequest::STATUS_PREPARING, MerchandiseRequest::STATUS_PENDING,
            MerchandiseRequest::STATUS_PARTIALLY_FULFILLED], true), 409, 'El pedido ya no admite operaciones de packing.');
    }
}
