<?php

namespace App\Services\DailyOperations;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\DailyOperationLine;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LogisticsBilling
{
    public function __construct(private readonly BillingSources $sources, private readonly AuditLogService $audit, private readonly BillingAdjustments $adjustments) {}

    public function refresh(Client $client, string $month, User $actor): void
    {
        DB::transaction(function () use ($client, $month, $actor): void {
            $period = $this->lockPeriod($client, $month);
            $this->assertOpen($period);
            $this->capture($client, $period, $actor);
        }, 3);
    }

    public function addRate(Client $client, object $service, array $data, User $actor): void
    {
        $unit = $data['unit'];
        $allowedUnits = BillingSources::SOURCE_UNITS[$service->source] ?? [$service->unit];
        if (! in_array($unit, $allowedUnits, true)) {
            throw ValidationException::withMessages(['unit' => 'La operación no acredita esa unidad de facturación.']);
        }

        $rate = [
            'unit' => $unit,
            'price_ticks' => BillingAmounts::parse($data['price'], 4, 'price'),
            'minimum_milli' => BillingAmounts::parse($data['minimum'], 3, 'minimum'),
            'step_milli' => BillingAmounts::parse($data['round_step'], 3, 'round_step'),
            'surcharge_bps' => BillingAmounts::parse($data['surcharge'], 2, 'surcharge'),
        ];
        if ($rate['price_ticks'] > 999_999_999 || $rate['step_milli'] < 1 || $rate['surcharge_bps'] > 10_000) {
            throw ValidationException::withMessages(['rate' => 'El precio máximo es 99.999,9999 €, el incremento debe ser positivo y el recargo no puede superar el 100 %.']);
        }

        DB::transaction(function () use ($client, $service, $data, $rate, $actor): void {
            Client::query()->lockForUpdate()->findOrFail($client->id);
            $key = ['client_id' => $client->id, 'billing_service_id' => $service->id, 'valid_from' => $data['valid_from']];
            $previous = DB::table('billing_rates')->where($key)->first();
            if ($previous) {
                foreach ($rate as $column => $value) {
                    if ((string) $previous->$column !== (string) $value) {
                        throw ValidationException::withMessages(['valid_from' => 'Ya existe otra versión para esa fecha. Registra una fecha de inicio distinta.']);
                    }
                }

                return;
            }

            $id = DB::table('billing_rates')->insertGetId($rate + $key + ['created_by' => $actor->id, 'created_at' => now()]);
            $this->audit->record('billing.rate_added', 'daily_operations', 'Versión de tarifa logística registrada.',
                auditable: $client, user: $actor, clientId: $client->id, newValues: $rate + $key, metadata: ['rate_id' => $id]);
        }, 3);
    }

    public function addExtra(Client $client, object $service, array $data, User $actor): void
    {
        $quantity = BillingAmounts::parse($data['quantity'], 3, 'quantity');
        if ($quantity < 1) {
            throw ValidationException::withMessages(['quantity' => 'Registra una cantidad positiva.']);
        }
        $date = $data['performed_on'];
        $month = Carbon::parse($date)->startOfMonth()->toDateString();
        DB::transaction(function () use ($client, $service, $data, $actor, $quantity, $date, $month): void {
            $period = $this->lockPeriod($client, $month);
            $key = isset($data['work_id']) ? 'work:'.$data['work_id'] : 'extra:'.strtolower($data['operation_key']);
            if (isset($data['daily_line_id'])) {
                $line = DailyOperationLine::query()->whereKey($data['daily_line_id'])->where('is_auto_generated', false)
                    ->whereHas('day', fn ($query) => $query->where('client_id', $client->id)->whereDate('operation_date', $date))->firstOrFail();
                $key = 'daily-line:'.$line->id;
            }
            $measures = [$service->unit => $quantity];
            $previous = DB::table('billing_operations')->where('client_id', $client->id)->where('source_key', $key)->first();
            if ($previous) {
                abort_unless((int) $previous->billing_service_id === (int) $service->id && $previous->performed_on === $date
                    && $previous->reference === $data['reference'] && $previous->evidence === $data['evidence']
                    && json_decode($previous->measures, true, flags: JSON_THROW_ON_ERROR) === $measures, 409, 'El origen ya tiene otra operación facturable.');

                return;
            }

            $this->assertOpen($period);
            $id = DB::table('billing_operations')->insertGetId([
                'billing_period_id' => $period->id, 'client_id' => $client->id, 'billing_service_id' => $service->id,
                'source_key' => $key, 'performed_on' => $date, 'reference' => $data['reference'],
                'measures' => json_encode($measures, JSON_THROW_ON_ERROR), 'evidence' => $data['evidence'],
                'created_by' => $actor->id, 'created_at' => now(),
            ]);
            $this->audit->record('billing.extra_added', 'daily_operations', 'Servicio adicional validado por Administración.',
                auditable: $client, user: $actor, clientId: $client->id, metadata: ['operation_id' => $id, 'reference' => $data['reference'], 'source' => $key]);
        }, 3);
    }

    public function correctDraft(Client $client, string $month, array $data, User $actor): void
    {
        $quantity = BillingAmounts::parse($data['quantity'], 3, 'quantity');
        $expected = BillingAmounts::parse($data['expected_quantity'], 3, 'expected_quantity');
        $key = strtolower($data['operation_key']);
        DB::transaction(function () use ($client, $month, $data, $quantity, $expected, $key, $actor): void {
            $period = $this->lockPeriod($client, $month);
            $operation = DB::table('billing_operations as o')->join('billing_services as s', 's.id', '=', 'o.billing_service_id')
                ->where('o.billing_period_id', $period->id)->where('o.id', $data['operation_id'])->where('s.source', 'extra')
                ->firstOrFail(['o.id', 'o.measures', 'o.superseded_at', 's.unit']);
            $meta = ['operation_id' => (int) $operation->id, 'expected_milli' => $expected, 'quantity_milli' => $quantity, 'reason' => $data['reason']];
            $previous = AuditLog::query()->where('client_id', $client->id)->where('event', 'billing.draft_corrected')
                ->where('correlation_id', $key)->first();
            if ($previous) {
                abort_unless($previous->metadata == $meta, 409);

                return;
            }

            $this->assertOpen($period);
            $before = json_decode($operation->measures, true, flags: JSON_THROW_ON_ERROR)[$operation->unit];
            abort_unless($operation->superseded_at === null && $before === $expected, 409, 'El cargo ya no coincide con lo revisado.');
            if ($before === $quantity) {
                throw ValidationException::withMessages(['quantity' => 'Indica la cantidad corregida o cero para anular el cargo.']);
            }
            DB::table('billing_operations')->where('id', $operation->id)->update([
                'measures' => json_encode([$operation->unit => $quantity], JSON_THROW_ON_ERROR), 'superseded_at' => $quantity === 0 ? now() : null,
            ]);
            $this->audit->record('billing.draft_corrected', 'daily_operations', 'Cargo manual del borrador corregido.',
                auditable: $client, user: $actor, clientId: $client->id, metadata: $meta, correlationId: $key);
        }, 3);
    }

    public function preview(Client $client, string $month): array
    {
        $period = DB::table('billing_periods')->where('client_id', $client->id)->where('month', $month)->first();
        if ($period?->reviewed_at !== null) {
            return json_decode($period->snapshot, true, flags: JSON_THROW_ON_ERROR) + [
                'closed' => true, 'reviewed_at' => $period->reviewed_at, 'review_note' => $period->review_note,
                'reviewed_by' => User::query()->whereKey($period->reviewed_by)->value('name'),
            ];
        }

        $rates = DB::table('billing_rates')->where('client_id', $client->id)->orderByDesc('valid_from')->get()->groupBy('billing_service_id');
        $operations = $period ? DB::table('billing_operations as o')->join('billing_services as s', 's.id', '=', 'o.billing_service_id')
            ->where('o.billing_period_id', $period->id)->whereNull('o.superseded_at')
            ->orderBy('o.performed_on')->orderBy('o.id')->get(['o.*', 's.name as service', 's.source', 's.unit as default_unit']) : collect();
        $rows = [];
        $verifiedDays = [];
        foreach ($operations as $operation) {
            $measures = json_decode($operation->measures, true, flags: JSON_THROW_ON_ERROR);
            $rate = $rates->get($operation->billing_service_id)?->first(fn ($version) => $version->valid_from <= $operation->performed_on);
            $unit = $rate->unit ?? $operation->default_unit;
            $measured = $measures[$unit] ?? null;

            if ($operation->source === 'storage') {
                $verifiedDays[] = $operation->performed_on;
                if ($measured === 0) {
                    continue;
                }
            }

            $issue = match (true) {
                $rate === null => 'Sin tarifa vigente',
                $measured === null => 'Unidad pendiente de acreditar',
                $measured > BillingAmounts::MAX_QUANTITY => 'Cantidad por encima del límite de cálculo',
                default => null,
            };
            $charge = $issue === null ? BillingAmounts::charge($measured, $rate) : ['quantity' => null, 'cents' => null];
            $rows[] = $charge + [
                'id' => (int) $operation->id, 'date' => $operation->performed_on, 'service' => $operation->service,
                'source' => $operation->source_key, 'reference' => $operation->reference, 'evidence' => $operation->evidence,
                'unit' => $unit, 'measured' => $measured, 'rate_id' => $rate?->id, 'valid_from' => $rate?->valid_from,
                'price' => $rate?->price_ticks, 'surcharge' => $rate?->surcharge_bps,
                'minimum' => $rate?->minimum_milli, 'step' => $rate?->step_milli, 'issue' => $issue,
            ];
        }

        if ($period) {
            $rows = [...$rows, ...$this->adjustments->rows($period->id, $month)];
        }

        $lastDay = Carbon::parse($month)->endOfMonth()->toDateString();
        $storage = DB::table('billing_services')->where('source', 'storage')->value('id');
        $started = $rates->get($storage)?->where('valid_from', '<=', $lastDay)->min('valid_from');
        $missingDays = $started === null ? [] : array_values(array_diff(
            collect(CarbonPeriod::create(max($month, $started), $lastDay))->map->toDateString()->all(), $verifiedDays,
        ));

        $snapshot = [
            'rows' => $rows, 'total' => array_sum(array_column($rows, 'cents')),
            'issues' => count(array_filter(array_column($rows, 'issue'))), 'missing_days' => $missingDays,
            'verified_days' => count(array_unique($verifiedDays)),
        ];

        return $snapshot + ['closed' => false, 'review_key' => $this->reviewKey($snapshot)];
    }

    public function close(Client $client, string $month, string $key, string $note, User $actor): void
    {
        DB::transaction(function () use ($client, $month, $key, $note, $actor): void {
            $period = $this->lockPeriod($client, $month);
            if ($period->reviewed_at !== null) {
                abort_unless($this->reviewKey(json_decode($period->snapshot, true, flags: JSON_THROW_ON_ERROR)) === $key
                    && (int) $period->reviewed_by === (int) $actor->id && $period->review_note === $note, 409);

                return;
            }

            $this->capture($client, $period, $actor);
            $snapshot = $this->preview($client, $month);
            if ($snapshot['review_key'] !== $key || $snapshot['issues'] > 0 || $snapshot['missing_days'] !== []
                || $snapshot['rows'] === [] || Carbon::parse($month)->endOfMonth()->isToday() || Carbon::parse($month)->endOfMonth()->isFuture()) {
                throw ValidationException::withMessages(['review' => 'Para cerrar, actualiza el borrador y revisa todas las tarifas, mediciones y días de almacenaje. El mes debe haber terminado.']);
            }
            unset($snapshot['closed'], $snapshot['review_key']);
            DB::table('billing_periods')->where('id', $period->id)->update([
                'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'reviewed_at' => now(), 'reviewed_by' => $actor->id, 'review_note' => $note,
            ]);
            $this->audit->record('billing.period_closed', 'daily_operations', 'Preliquidación mensual revisada y consolidada.',
                auditable: $client, user: $actor, clientId: $client->id, metadata: ['period_id' => $period->id, 'month' => $month, 'total_cents' => $snapshot['total'], 'note' => $note]);
        }, 3);
    }

    private function capture(Client $client, object $period, User $actor): void
    {
        $services = DB::table('billing_services')->whereIn('source', array_keys(BillingSources::SOURCE_UNITS))->pluck('id', 'source');
        $known = DB::table('billing_operations')->where('billing_period_id', $period->id)->get()->keyBy('source_key');
        $packingFrom = DB::table('billing_rates')->where('client_id', $client->id)
            ->where('billing_service_id', $services->get('packing'))->min('valid_from');
        $processed = [];
        foreach ($this->sources->operations($client->id, $period->month, $packingFrom) as [$source, $key, $date, $reference, $measurements]) {
            $processed[$key] = true;
            $previous = $known->get($key);
            $values = [
                'performed_on' => $date, 'reference' => $reference, 'superseded_at' => null,
                'measures' => json_encode(array_map(fn (int $value): int => $value * 1000, $measurements), JSON_THROW_ON_ERROR),
            ];
            if ($previous === null) {
                if (DB::table('billing_operations')->where('client_id', $client->id)->where('source_key', $key)->exists()) {
                    throw ValidationException::withMessages(['period' => 'Un origen ya está en otro período. Concilia su fecha antes de cargarlo.']);
                }
                DB::table('billing_operations')->insert($values + [
                    'billing_period_id' => $period->id, 'client_id' => $client->id, 'billing_service_id' => $services[$source],
                    'source_key' => $key, 'created_by' => $actor->id, 'created_at' => now(),
                ]);
            } else {
                DB::table('billing_operations')->where('id', $previous->id)->update($values);
            }
        }

        $stale = $known->filter(fn ($row, $key) => $row->superseded_at === null && ! isset($processed[$key])
            && ! str_starts_with($key, 'extra:') && ! str_starts_with($key, 'daily-line:') && ! str_starts_with($key, 'work:'))->pluck('id');
        DB::table('billing_operations')->whereIn('id', $stale)->update(['superseded_at' => now()]);
    }

    private function lockPeriod(Client $client, string $month): object
    {
        Client::query()->lockForUpdate()->findOrFail($client->id);
        $key = ['client_id' => $client->id, 'month' => $month];
        DB::table('billing_periods')->insertOrIgnore($key);

        return DB::table('billing_periods')->where($key)->lockForUpdate()->firstOrFail();
    }

    private function assertOpen(object $period): void
    {
        abort_unless($period->reviewed_at === null, 409, 'El período ya está consolidado.');
    }

    private function reviewKey(array $snapshot): string
    {
        return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
    }
}
