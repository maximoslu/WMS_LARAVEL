<?php

namespace App\Services\DailyOperations;

use App\Models\Client;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class BillingAdjustments
{
    public function __construct(private readonly AuditLogService $audit) {}

    public function register(Client $client, string $month, array $data, User $actor): void
    {
        $quantity = BillingAmounts::parse($data['quantity'], 3, 'quantity');
        $key = strtolower($data['operation_key']);
        DB::transaction(function () use ($client, $month, $data, $quantity, $key, $actor): void {
            Client::query()->lockForUpdate()->findOrFail($client->id);
            $period = DB::table('billing_periods')->where('client_id', $client->id)->where('month', $month)->first();
            $original = DB::table('billing_operations as o')->join('billing_periods as p', 'p.id', '=', 'o.billing_period_id')
                ->where('o.client_id', $client->id)->where('o.id', $data['operation_id'])->whereNotNull('p.reviewed_at')
                ->firstOrFail(['o.source_key', 'p.month', 'p.snapshot']);
            abort_unless($original->month < $month, 422, 'El ajuste debe registrarse en un período posterior al cargo.');
            $existing = DB::table('billing_adjustments')->where('client_id', $client->id)->where('operation_key', $key)->first();
            if ($existing) {
                abort_unless((int) $existing->target_period_id === (int) $period?->id
                    && (int) $existing->original_operation_id === (int) $data['operation_id']
                    && (int) $existing->corrected_milli === $quantity && $existing->reason === $data['reason']
                    && (int) $existing->previous_cents === (int) $data['expected_cents'], 409);

                return;
            }

            abort_if($period?->reviewed_at !== null, 409, 'El período destino ya está consolidado.');
            $row = collect(json_decode($original->snapshot, true, flags: JSON_THROW_ON_ERROR)['rows'])
                ->firstWhere('id', (int) $data['operation_id']);
            abort_unless($row && $row['source'] === $original->source_key && $row['rate_id'] !== null, 404);
            $later = DB::table('billing_adjustments as a')->join('billing_periods as p', 'p.id', '=', 'a.target_period_id')
                ->where('a.original_operation_id', $data['operation_id'])->orderByDesc('a.id')->first(['a.corrected_cents', 'p.month']);
            abort_if($later && $later->month > $month, 409, 'Hay una corrección registrada en un período posterior.');
            $before = (int) ($later->corrected_cents ?? $row['cents']);
            abort_unless($before === (int) $data['expected_cents'], 409, 'El importe conciliado del origen ha cambiado.');

            $rate = (object) [
                'minimum_milli' => $row['minimum'], 'step_milli' => $row['step'],
                'price_ticks' => $row['price'], 'surcharge_bps' => $row['surcharge'],
            ];
            $after = $quantity === 0 ? 0 : BillingAmounts::charge($quantity, $rate)['cents'];
            if ($after === $before) {
                throw ValidationException::withMessages(['quantity' => 'La cantidad corregida no cambia el importe.']);
            }
            $periodId = $period?->id ?? DB::table('billing_periods')->insertGetId(['client_id' => $client->id, 'month' => $month]);
            $id = DB::table('billing_adjustments')->insertGetId([
                'client_id' => $client->id, 'original_operation_id' => $data['operation_id'], 'target_period_id' => $periodId,
                'operation_key' => $key, 'previous_cents' => $before, 'corrected_cents' => $after,
                'corrected_milli' => $quantity, 'reason' => $data['reason'], 'created_by' => $actor->id, 'created_at' => now(),
            ]);
            $this->audit->record('billing.adjusted', 'daily_operations', 'Ajuste de cargo de un período consolidado.',
                auditable: $client, user: $actor, clientId: $client->id, oldValues: ['cents' => $before], newValues: ['cents' => $after],
                metadata: ['adjustment_id' => $id, 'operation_id' => $data['operation_id'], 'month' => $month, 'reason' => $data['reason']]);
        }, 3);
    }

    public function rows(int $periodId, string $month): array
    {
        return DB::table('billing_adjustments as a')->join('billing_operations as o', 'o.id', '=', 'a.original_operation_id')
            ->join('billing_services as s', 's.id', '=', 'o.billing_service_id')
            ->where('target_period_id', $periodId)->orderBy('a.id')->get([
                'a.*', 'o.reference', 's.name as service',
            ])->map(fn ($row) => [
                'id' => -(int) $row->id, 'date' => $month, 'service' => 'Ajuste · '.$row->service,
                'source' => 'adjustment:'.$row->id, 'reference' => $row->reference.' · operación #'.$row->original_operation_id,
                'evidence' => $row->reason, 'unit' => 'service', 'measured' => null, 'quantity' => null, 'rate_id' => null,
                'valid_from' => null, 'price' => null, 'surcharge' => null, 'minimum' => null, 'step' => null, 'issue' => null,
                'cents' => (int) $row->corrected_cents - (int) $row->previous_cents,
            ])->all();
    }
}
