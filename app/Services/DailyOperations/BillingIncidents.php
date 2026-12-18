<?php

namespace App\Services\DailyOperations;

use App\Models\BillingServiceWork;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\GuidedPickingRun;
use App\Models\OperationalTask;
use App\Models\User;
use App\Services\GoodsReceipts\InboundNotices;
use App\Services\GoodsReceipts\ReceiptQuarantine;
use App\Services\OperationalTasks\TaskAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class BillingIncidents
{
    public const KINDS = [
        'rate' => 'Tarifa pendiente',
        'measurement' => 'Medición pendiente',
        'work_review' => 'Servicio por revisar',
        'period_review' => 'Preliquidación por revisar',
    ];

    public function __construct(
        private readonly LogisticsBilling $billing,
        private readonly TaskAccess $tasks,
    ) {}

    public function read(Client $client, string $month, User $actor): array
    {
        $start = $month.'-01';
        $end = Carbon::parse($start)->addMonth()->toDateString();
        $draft = $this->billing->preview($client, $start);
        $rows = [];
        if (! $draft['closed']) {
            foreach ($draft['rows'] as $entry) {
                $kind = match (true) {
                    $entry['issue'] === null => 'period_review',
                    $entry['rate_id'] === null => 'rate',
                    default => 'measurement',
                };
                $rows[] = $entry + [
                    'kind' => $kind, 'detail' => $entry['issue'] ?? 'Importe valorado, pendiente de consolidación.',
                ];
            }
            foreach ($draft['missing_days'] as $date) {
                if ($date < today()->toDateString()) {
                    $rows[] = [
                        'kind' => 'measurement', 'date' => $date, 'service' => 'Almacenaje',
                        'source' => 'storage-day', 'reference' => 'Operaciones diarias',
                        'detail' => 'Día sin medición acreditada.', 'cents' => null,
                    ];
                }
            }
        }

        $approved = DB::table('billing_operations')->where('client_id', $client->id)
            ->where('performed_on', '>=', $start)->where('performed_on', '<', $end)
            ->where('source_key', 'like', 'work:%')->pluck('source_key')->map(fn ($key) => (int) substr($key, 5));
        $visibleWork = $this->tasks->visible($actor)->where('source_type', BillingServiceWork::SOURCE)
            ->where('client_id', $client->id)->where('status', OperationalTask::CLOSED)->whereNotNull('closed_by')
            ->where('closed_at', '>=', $start)->where('closed_at', '<', $end)
            ->select(['id', 'source_id', 'client_id', 'warehouse_id', 'closed_at']);
        $work = DB::table('billing_service_works as w')
            ->joinSub($visibleWork, 'task', function ($join): void {
                $join->on('task.source_id', '=', 'w.id')->on('task.client_id', '=', 'w.client_id')
                    ->on('task.warehouse_id', '=', 'w.warehouse_id');
            })
            ->join('billing_services as s', 's.id', '=', 'w.billing_service_id')
            ->join('warehouses as site', 'site.id', '=', 'w.warehouse_id')
            ->whereIntegerNotInRaw('w.id', $approved)
            ->get(['w.id', 'w.reference', 's.name as service', 's.unit', 'site.name as warehouse', 'task.id as task_id', 'task.closed_at']);

        foreach ($work as $entry) {
            $rows[] = [
                'kind' => 'work_review', 'date' => Carbon::parse($entry->closed_at)->toDateString(), 'service' => $entry->service,
                'source' => 'work:'.$entry->id, 'reference' => $entry->reference, 'warehouse' => $entry->warehouse,
                'detail' => $draft['closed']
                    ? 'El período está consolidado. Revisa el caso con Administración.'
                    : 'Tarea cerrada. Revisa la cantidad y la evidencia del servicio.',
                'cents' => null, 'unit' => $entry->unit, 'work_id' => (int) $entry->id, 'task_id' => (int) $entry->task_id,
            ];
        }

        return [
            'closed' => $draft['closed'], 'captured' => $draft['rows'] !== [] || $draft['verified_days'] > 0,
            'rows' => collect($rows)->sortByDesc('date')->values(),
        ];
    }

    public function origin(Client $client, User $actor, array $row): ?string
    {
        [$type, $key] = array_pad(explode(':', $row['source'], 2), 2, null);
        $id = ctype_digit($key ?? '') ? (int) $key : null;

        return match ($type) {
            'dispatch' => $id && GoodsDispatch::query()->where('client_id', $client->id)->whereKey($id)->exists()
                ? route('dispatches.show', $id) : null,
            'receipt' => $id ? $this->receiptOrigin($client, $actor, $id) : null,
            'storage', 'storage-day', 'daily-line' => route('daily-operations.index', ['client_id' => $client->id, 'date' => $row['date']]),
            'packing' => $id ? $this->packingOrigin($client, $actor, $id) : null,
            'picking' => $id ? $this->taskOrigin($client, $actor, GuidedPickingRun::query()->whereKey($id)->value('operational_task_id')) : null,
            'work' => isset($row['task_id']) ? route('operational-tasks.show', $row['task_id']) : $this->taskOrigin(
                $client, $actor, $this->tasks->visible($actor)->where('client_id', $client->id)
                    ->where('source_type', BillingServiceWork::SOURCE)->where('source_id', $id)->value('id'),
            ),
            default => null,
        };
    }

    private function receiptOrigin(Client $client, User $actor, int $id): ?string
    {
        $receipt = GoodsReceipt::query()->with(['inboundNotice', 'quarantineCases'])
            ->where('client_id', $client->id)->whereDoesntHave('returnLine')->find($id);
        if (! $receipt) {
            return null;
        }

        try {
            app(InboundNotices::class)->authorizeReceipt($actor, $receipt);
            foreach ($receipt->quarantineCases as $case) {
                app(ReceiptQuarantine::class)->authorizeCase($actor, $receipt, $case);
            }
        } catch (HttpExceptionInterface $error) {
            if (! in_array($error->getStatusCode(), [403, 404], true)) {
                throw $error;
            }

            return null;
        }

        return route('goods-receipts.show', $id);
    }

    private function packingOrigin(Client $client, User $actor, int $id): ?string
    {
        $warehouse = DB::table('packing_jobs')->where('client_id', $client->id)->where('id', $id)->value('warehouse_id');

        return $warehouse && $this->tasks->allows($actor, $client->id, (int) $warehouse) ? route('packing.show', $id) : null;
    }

    private function taskOrigin(Client $client, User $actor, ?int $task): ?string
    {
        return $task && $this->tasks->visible($actor)->where('client_id', $client->id)->whereKey($task)->exists()
            ? route('operational-tasks.show', $task) : null;
    }
}
