<?php

namespace App\Services\DailyOperations;

use App\Models\BillingServiceWork;
use App\Models\Client;
use App\Models\OperationalTask;
use App\Models\Role;
use App\Models\User;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\OperationalTasks\TaskCommands;
use Illuminate\Support\Facades\DB;

final class BillingWork
{
    public function __construct(
        private readonly TaskAccess $access,
        private readonly TaskCommands $tasks,
        private readonly LogisticsBilling $billing,
    ) {}

    public function create(Client $client, array $data, User $actor): void
    {
        DB::transaction(function () use ($client, $data, $actor): void {
            Client::query()->lockForUpdate()->findOrFail($client->id);
            $service = DB::table('billing_services')->where('source', 'extra')->where('id', $data['service_id'])->firstOrFail();
            $key = strtolower($data['operation_key']);
            $fields = [
                'client_id' => $client->id, 'warehouse_id' => $data['warehouse_id'],
                'billing_service_id' => $service->id, 'reference' => $data['reference'],
                'instruction' => $data['instruction'], 'created_by' => $actor->id,
            ];
            $work = BillingServiceWork::query()->where('operation_key', $key)->first();
            if ($work) {
                foreach ($fields as $field => $value) {
                    abort_unless((string) $work->$field === (string) $value, 409);
                }
            } else {
                $work = BillingServiceWork::query()->create($fields + ['operation_key' => $key]);
            }
            $this->tasks->create($actor, [
                'operation_key' => $key, 'client_id' => $client->id, 'warehouse_id' => $data['warehouse_id'],
                'kind' => 'servicio-logistico', 'source_type' => BillingServiceWork::SOURCE, 'source_id' => $work->id,
                'occurrence' => 'execution', 'priority' => 'normal',
                'steps' => [['instruction' => $data['instruction'], 'kind' => 'check', 'required' => true]],
            ]);
        }, 3);
    }

    public function approve(Client $client, int $id, array $data, User $actor): void
    {
        DB::transaction(function () use ($client, $id, $data, $actor): void {
            Client::query()->lockForUpdate()->findOrFail($client->id);
            $work = BillingServiceWork::query()->where('client_id', $client->id)->findOrFail($id);
            $task = OperationalTask::query()->where('source_type', BillingServiceWork::SOURCE)
                ->where('source_id', $work->id)->lockForUpdate()->sole();
            $actor = $this->access->actor($actor);
            abort_unless($actor->canAccessRole(Role::ADMINISTRACION), 403);
            $this->access->view($actor, $task, lock: true);
            abort_unless($task->status === OperationalTask::CLOSED && $task->closed_by !== null && $task->closed_at !== null,
                409, 'El operario debe completar y cerrar la tarea.');
            $service = DB::table('billing_services')->where('source', 'extra')->find($work->billing_service_id);
            $this->billing->addExtra($client, $service, [
                'work_id' => $work->id, 'operation_key' => $work->operation_key, 'quantity' => $data['quantity'],
                'reference' => $work->reference, 'performed_on' => $task->closed_at->toDateString(),
                'evidence' => $data['evidence'],
            ], $actor);
        }, 3);
    }
}
