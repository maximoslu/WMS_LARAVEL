<?php

namespace App\Http\Controllers;

use App\Enums\MerchandiseRequestServiceLevel;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GuidedPickingRun;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Stock\GuidedPicking;
use App\Services\Stock\GuidedPickingQueue;
use App\Services\Stock\GuidedPickingReplan;
use App\Services\Stock\PackingStation;
use App\Support\WmsNavigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class GuidedPickingController extends Controller
{
    public function __construct(private readonly TaskAccess $access, private readonly GuidedPicking $picking) {}

    public function index(Request $request, GuidedPickingQueue $queue, PackingStation $packing): View
    {
        abort_unless(GuidedPicking::enabled(), 404);
        $actor = $this->access->actor($request->user());
        $clients = Client::query()->where('active', true)->whereNotNull('stock_reservations_enabled_at')
            ->orderBy('name')->get()->reject(fn (Client $client) => $client->allowsUnitStockDeficit());
        $warehouses = Warehouse::query()->where('active', true)->orderBy('name')->get();
        $grants = OperationalTaskScope::query()->where('user_id', $actor->id)->where('enabled', true)
            ->get()->mapWithKeys(fn ($row) => [$row->client_id.':'.$row->warehouse_id => true]);
        $scopes = $clients->flatMap(fn ($client) => $warehouses
            ->filter(fn ($warehouse) => ($warehouse->client_id === null || (int) $warehouse->client_id === (int) $client->id)
                && ($actor->client_id === null || (int) $actor->client_id === (int) $client->id)
                && ($actor->isSuperAdmin() || $grants->has($client->id.':'.$warehouse->id)))
            ->mapWithKeys(fn ($warehouse) => [$client->id.':'.$warehouse->id => [$client, $warehouse]]));
        $scope = $request->input('scope', $scopes->keys()->first());
        abort_if($scope !== null && (! is_string($scope) || ! $scopes->has($scope)), 404);
        [$client, $warehouse] = $scopes->get($scope, [null, null]);
        $stages = ['all' => 'Todos', 'pending' => 'Pendientes', 'working' => 'En preparación', 'prepared' => 'Preparados', 'incident' => 'Con incidencias', 'risk' => 'En riesgo'];
        $stage = $request->input('stage', 'all');
        abort_unless(is_string($stage) && isset($stages[$stage]), 404);
        $orders = $runs = $operators = collect();
        $proposal = null;
        $alternativeRun = null;
        $workload = collect();
        $riskCount = 0;
        $filters = $request->validate(['operator' => ['nullable', 'integer', 'min:1'], 'order' => ['nullable', 'integer', 'min:1']]);
        $operatorFilter = isset($filters['operator']) ? (int) $filters['operator'] : null;
        $historyOrder = isset($filters['order']) ? (int) $filters['order'] : null;
        if ($client && $warehouse) {
            $orders = MerchandiseRequest::query()->withCount('lines')->where('client_id', $client->id)
                ->whereIn('status', GuidedPicking::pendingStates())->whereHas('lines')
                ->whereDoesntHave('goodsDispatches', fn ($query) => $query->where('status', '<>', GoodsDispatch::STATUS_CANCELLED))
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('guided_pickings')
                    ->whereColumn('merchandise_request_id', 'merchandise_requests.id')->whereNull('cancelled_at'));
            [$duePending, $dueValues] = $queue->dueCondition('merchandise_requests');
            $unassignedRisk = (clone $orders)->whereRaw("($duePending)", $dueValues)->count();
            $orders = $orders->when($stage === 'risk', fn ($query) => $query->whereRaw("($duePending)", $dueValues))
                ->orderByRaw('CASE WHEN service_level = ? OR requested_date < ? THEN 0 ELSE 1 END',
                    [MerchandiseRequestServiceLevel::SAME_DAY->value, today()->addDay()->toDateString()])
                ->orderByRaw('CASE WHEN requested_date IS NULL THEN 1 ELSE 0 END')->orderBy('requested_date')
                ->oldest('id')->paginate(20, pageName: 'pending_page')->withQueryString();

            $latest = DB::table('guided_pickings')->whereNull('cancelled_at')->selectRaw('MAX(id)')->groupBy('merchandise_request_id');
            $reportsShortage = fn ($query) => $query->whereColumn('picked_units', '<', 'planned_units');
            $runs = GuidedPickingRun::query()->whereNull('guided_pickings.cancelled_at')
                ->when($historyOrder === null, fn ($query) => $query->whereIn('guided_pickings.id', $latest),
                    fn ($query) => $query->where('guided_pickings.merchandise_request_id', $historyOrder))
                ->join('operational_tasks as task_sort', 'task_sort.id', '=', 'guided_pickings.operational_task_id')
                ->join('merchandise_requests as order_sort', 'order_sort.id', '=', 'guided_pickings.merchandise_request_id')
                ->where('task_sort.client_id', $client->id)->where('task_sort.warehouse_id', $warehouse->id)
                ->select('guided_pickings.*')->with(['task.assignedTo', 'order', 'lines', 'previous'])
                ->withExists(['lines as physical_uncertain' => fn ($query) => $query->whereHas('step', fn ($step) => $step
                    ->where('kind', 'physical')->where('status', OperationalTask::IN_PROGRESS))]);

            abort_if($historyOrder !== null && ! (clone $runs)->exists(), 404);

            if ($request->filled('proposal')) {
                $data = $request->validate(['proposal' => ['integer', 'min:1']]);
                $alternativeRun = (clone $runs)->whereIn('guided_pickings.id', $latest)
                    ->whereNotNull('handed_off_at')->whereHas('lines', $reportsShortage)
                    ->findOrFail($data['proposal']);
                $proposal = app(GuidedPickingReplan::class)->proposal($alternativeRun);
            }
            [$due, $values] = $queue->dueCondition('order_sort');
            $risk = fn ($query) => $query->where('task_sort.status', OperationalTask::INCIDENT)
                ->orWhere(fn ($entry) => $entry->whereRaw("($due)", $values)
                    ->where(fn ($requireWork) => $requireWork->where('task_sort.status', '<>', OperationalTask::CLOSED)
                        ->orWhereHas('lines', $reportsShortage)));
            $riskCount = $unassignedRisk + (clone $runs)->where($risk)->count();
            $runs = $runs->when($stage === 'working', fn ($query) => $query->whereIn('task_sort.status',
                [OperationalTask::PENDING, OperationalTask::IN_PROGRESS, OperationalTask::PAUSED]))
                ->when($stage === 'prepared', fn ($query) => $query->whereNotNull('handed_off_at')->whereDoesntHave('lines', $reportsShortage))
                ->when($stage === 'incident', fn ($query) => $query->where(fn ($query) => $query->where('task_sort.status', OperationalTask::INCIDENT)
                    ->orWhere(fn ($query) => $query->whereNotNull('handed_off_at')->whereHas('lines', $reportsShortage))))
                ->when($stage === 'risk', fn ($query) => $query->where($risk))
                ->when($operatorFilter !== null, fn ($query) => $query->where('task_sort.assignee_id', $operatorFilter));
            $runs = $queue->withNextLocation($runs, $client->id, $warehouse->id, 'task_sort');
            $runs = $historyOrder === null
                ? $queue->byLocation($runs->orderBy('task_sort.priority'))->orderBy('order_sort.requested_date')->orderBy('guided_pickings.id')
                : $runs->orderBy('guided_pickings.id');
            $runs = $runs->paginate(20, pageName: 'runs_page')->withQueryString();
            $operators = User::query()->where('active', true)->whereHas('role', fn ($query) => $query->where('slug', Role::ALMACEN))
                ->where(fn ($query) => $query->whereNull('client_id')->orWhere('client_id', $client->id))
                ->whereIn('id', OperationalTaskScope::query()->where('client_id', $client->id)->where('warehouse_id', $warehouse->id)
                    ->where('enabled', true)->select('user_id'))->orderBy('name')->get();
            abort_if($operatorFilter !== null && ! $operators->contains('id', $operatorFilter), 404);
            $workload = $queue->workload($client->id, $warehouse->id);
        } elseif ($historyOrder !== null || $operatorFilter !== null) {
            abort(404);
        }

        return view('picking.index', compact('scopes', 'scope', 'client', 'warehouse', 'orders', 'runs', 'operators', 'stages', 'stage', 'proposal', 'alternativeRun', 'workload', 'operatorFilter', 'historyOrder', 'riskCount') + [
            'navigationSections' => WmsNavigation::sectionsForUser($actor),
            'packingEnabled' => $client && $warehouse && $packing->profile($client->id, $warehouse->id)?->enabled,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'order_id' => ['required', 'integer', 'min:1'], 'warehouse_id' => ['required', 'integer', 'min:1'],
            'operator_id' => ['required', 'integer', 'min:1'], 'operation_key' => ['required', 'uuid'],
        ]);
        $run = $this->picking->create($this->access->actor($request->user()), (int) $data['order_id'],
            (int) $data['warehouse_id'], (int) $data['operator_id'], $data['operation_key']);

        return to_route('picking.index', ['scope' => $run->task->client_id.':'.$run->task->warehouse_id])
            ->with('status', 'Preparación asignada. Ya está disponible en la PDA.');
    }

    public function pack(Request $request, GuidedPickingRun $run, PackingStation $packing): RedirectResponse
    {
        $task = $run->task;
        $this->access->view($this->access->actor($request->user()), $task);
        $handoff = $this->picking->handoff($run->merchandise_request_id, $task->warehouse_id, $run->preparation_uuid);

        return to_route('packing.show', $packing->enqueue($run->order, $task->warehouse_id, $run->preparation_uuid, $handoff['quantities']));
    }

    public function manage(Request $request, GuidedPickingRun $run, TaskCommands $commands): RedirectResponse
    {
        abort_unless(GuidedPicking::enabled(), 404);
        $data = $request->validate([
            'action' => ['required', 'in:resolve,reassign,review,cancel,continue'],
            'reason' => ['required_unless:action,continue', 'nullable', 'string', 'max:1000'],
            'operator_id' => ['required_if:action,reassign,continue', 'nullable', 'integer', 'min:1'],
            'operation_key' => ['required', 'uuid'], 'version' => ['required', 'integer', 'min:1'],
        ]);
        $actor = $this->access->actor($request->user());
        if ($data['action'] === 'continue') {
            $task = $run->task;
            $this->picking->create($actor, $run->merchandise_request_id, $task->warehouse_id, (int) $data['operator_id'], $data['operation_key'], $run);

            return to_route('picking.index', ['scope' => $task->client_id.':'.$task->warehouse_id, 'stage' => 'working'])
                ->with('status', 'Continuación asignada. La entrega anterior se conserva.');
        }

        DB::transaction(function () use ($data, $run, $actor, $commands): void {
            $task = OperationalTask::query()->lockForUpdate()->findOrFail($run->operational_task_id);
            $this->access->view($actor, $task, lock: true);
            $order = MerchandiseRequest::query()->with('client')->lockForUpdate()->findOrFail($run->merchandise_request_id);
            $run->refresh();
            abort_if($run->cancelled_at !== null, 409);
            if ($data['action'] === 'review') {
                abort_unless($run->handed_off_at && ! $run->reviewed_at && ! empty($run->handoff['pending']), 409);
                $latest = GuidedPickingRun::query()->where('merchandise_request_id', $order->id)
                    ->whereNull('cancelled_at')->latest('id')->lockForUpdate()->first();
                abort_unless($latest?->is($run), 409, 'El saldo pendiente ya corresponde a otra tanda.');
                app(GuidedPickingReplan::class)->protectAndRelease($order, $run, $this->picking->history($order->id), $actor);
                $run->update(['reviewed_at' => now(), 'reviewed_by' => $actor->id, 'review_note' => $data['reason']]);
            } elseif ($data['action'] === 'cancel') {
                abort_unless($task->status === OperationalTask::PENDING && ! $task->hasActiveAssignment()
                    && (int) $data['version'] === $task->version, 409, 'Solo se puede cancelar una preparación sin iniciar.');
                $run->update(['cancelled_at' => now(), 'reviewed_by' => $actor->id, 'review_note' => $data['reason']]);
                $task->forgetAssignment();
                $task->fill(['status' => OperationalTask::CLOSED, 'closed_by' => $actor->id, 'closed_at' => now(),
                    'version' => $task->version + 1])->save();
            } else {
                $commands->execute($actor, $task->id, [
                    'action' => $data['action'], 'reason' => $data['reason'], 'version' => $data['version'],
                    'operation_key' => $data['operation_key'], 'assignee_id' => $data['operator_id'] ?? null,
                ]);
            }
        }, 3);

        return back()->with('status', 'Preparación actualizada.');
    }
}
