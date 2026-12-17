<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\InventoryMovement;
use App\Models\ReceiptQuarantineCase;
use App\Models\ReturnCase;
use App\Models\ReturnLine;
use App\Models\Role;
use App\Models\Warehouse;
use App\Services\Returns\ReturnAccess;
use App\Services\Returns\ReturnWorkflow;
use App\Support\WmsNavigation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ReturnCaseController extends Controller
{
    public function __construct(private readonly ReturnAccess $access, private readonly ReturnWorkflow $workflow) {}

    public function index(Request $request): View
    {
        $filter = $request->validate(['state' => ['nullable', Rule::in(array_keys(ReturnCase::STATES))]]);
        $actor = $request->user();
        $visible = $this->access->visible($actor);
        $quality = $request->routeIs('returns.quality');
        $cases = $visible->with(['client', 'warehouse', 'dispatch'])->withCount(['lines', 'lines as awaiting_count' => fn (Builder $query) => $query->whereIn('state', ['pending', 'inspected', 'held'])])
            ->when($quality, fn (Builder $query) => $query->where(fn (Builder $cases) => $cases->where('state', 'inspection')
                ->orWhereHas('lines', fn (Builder $lines) => $lines->where('state', 'held'))))
            ->when(filled($filter['state'] ?? null), fn (Builder $query) => $query->where('state', $filter['state']))
            ->latest('id')->paginate(20)->withQueryString();
        $quarantine = $quality ? ReceiptQuarantineCase::query()->whereIn('status', [ReceiptQuarantineCase::PENDING, ReceiptQuarantineCase::HELD])
            ->whereHas('receipt', function (Builder $receipts) use ($actor): void {
                $receipts->whereDoesntHave('returnLine')
                    ->when($actor->client_id !== null, fn (Builder $scope) => $scope->where('client_id', $actor->client_id))
                    ->when(! $actor->isSuperAdmin(), fn (Builder $scope) => $scope->whereExists(fn ($scopes) => $scopes->selectRaw('1')
                        ->from('operational_task_scopes')->where('user_id', $actor->id)->where('enabled', true)
                        ->whereColumn('client_id', 'goods_receipts.client_id')
                        ->whereColumn('warehouse_id', 'receipt_quarantine_cases.warehouse_id')));
            })->with(['receipt.client', 'receiptLine'])->latest('id')->paginate(10, pageName: 'quarantine_page') : null;

        return view('returns.index', [
            'cases' => $cases, 'quality' => $quality, 'quarantine' => $quarantine,
            'navigationSections' => WmsNavigation::sectionsForUser($actor),
        ]);
    }

    public function create(Request $request): View
    {
        $actor = $request->user();
        $this->access->visible($actor);
        $scope = fn ($query) => $query->from('operational_task_scopes')->where('user_id', $actor->id)->where('enabled', true);
        $clients = Client::query()->where('active', true)
            ->when($actor->client_id !== null, fn (Builder $query) => $query->whereKey($actor->client_id))
            ->when(! $actor->isSuperAdmin(), fn (Builder $query) => $query->whereIn('id', $scope(Client::query()->getQuery())->select('client_id')))
            ->orderBy('name')->get();
        $warehouses = Warehouse::query()->where('active', true)->when(! $actor->isSuperAdmin(), fn (Builder $query) => $query
            ->where(fn (Builder $usable) => $usable->whereIn('id', $scope(Warehouse::query()->getQuery())->select('warehouse_id'))
                ->when($actor->client_id === null && $actor->canAccessRole(Role::ADMINISTRACION), fn (Builder $global) => $global->orWhereNull('client_id'))))
            ->orderBy('name')->get();
        $dispatches = GoodsDispatch::query()->whereIn('client_id', $clients->modelKeys())->whereNotNull('stock_applied_at')
            ->whereIn('status', [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED])->latest('id')->limit(50)->get();

        return view('returns.create', [
            'clients' => $clients, 'warehouses' => $warehouses, 'dispatches' => $dispatches,
            'navigationSections' => WmsNavigation::sectionsForUser($actor),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $case = $this->workflow->create($request->user(), $request->validate([
            'operation_key' => ['required', 'uuid'], 'kind' => ['required', Rule::in(['announced', 'unannounced'])],
            'client_id' => ['nullable', 'integer', 'exists:clients,id'], 'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'dispatch_id' => ['required_if:kind,announced', 'nullable', 'integer'], 'external_reference' => ['nullable', 'string', 'max:120'],
            'reason' => ['required', 'string', 'max:1000'], 'requires_client_decision' => ['nullable', 'boolean'],
        ]));

        return to_route('returns.show', $case)->with('status', 'Expediente registrado.');
    }

    public function show(Request $request, ReturnCase $returnCase): View
    {
        $actor = $this->access->authorize($request->user(), $returnCase->client_id, $returnCase->warehouse_id);
        $case = $returnCase->load(['client', 'warehouse', 'dispatch.merchandiseRequest', 'lines.inspector', 'lines.receipt.quarantineCases', 'events.user']);
        $movements = $case->dispatch ? InventoryMovement::query()->where('client_id', $case->client_id)
            ->where('source_type', $case->dispatch->getMorphClass())->where('source_id', $case->dispatch->id)
            ->where('movement_type', InventoryMovement::DISPATCH)->where('units_delta', '<', 0)->where('units_after', '>=', 0)->whereNotNull('item_id')
            ->whereNotIn('id', InventoryMovement::query()->select('reversal_of_id')->whereNotNull('reversal_of_id')
                ->where('movement_type', InventoryMovement::REVERSAL))->orderBy('id')->get() : collect();

        return view('returns.show', [
            'case' => $case, 'movements' => $movements,
            'locations' => $case->warehouse->locations()->where('active', true)->orderBy('code')->get(),
            'manager' => $actor->canAccessRole(Role::ADMINISTRACION),
            'navigationSections' => WmsNavigation::sectionsForUser($actor),
        ]);
    }

    public function act(Request $request, ReturnCase $returnCase, string $action): RedirectResponse
    {
        $reason = ['required', 'string', 'max:1000'];
        $integer = ['required', 'integer', 'min:1'];
        $rules = match ($action) {
            'authorize' => ['reason' => $reason, 'requires_client_decision' => ['nullable', 'boolean']],
            'decline', 'arrive', 'close' => ['reason' => $reason],
            'identify' => ['client_id' => $integer, 'dispatch_id' => $integer, 'reason' => $reason],
            'add_line' => [
                'description' => ['nullable', 'string', 'max:255'], 'movement_id' => ['nullable', 'integer', 'min:1'],
                'expected' => ['required', 'integer', 'min:0', 'max:2147483647'],
            ],
            'link_line' => ['line_id' => $integer, 'movement_id' => $integer, 'reason' => $reason],
            'receive' => ['line_id' => $integer, 'received' => ['required', 'integer', 'min:0', 'max:2147483647'], 'reason' => $reason],
            'split' => [
                'line_id' => $integer, 'reason' => $reason,
                'expected' => ['required', 'integer', 'min:0', 'max:2147483647'],
                'received' => ['required', 'integer', 'min:0', 'max:2147483647'],
            ],
            'inspect' => [
                'line_id' => $integer, 'classification' => ['required', Rule::in(array_keys(ReturnLine::CLASSIFICATIONS))],
                'reason' => $reason, 'lot' => ['nullable', 'string', 'max:120'],
                'expiry_date' => ['nullable', 'date_format:Y-m-d'], 'best_before_date' => ['nullable', 'date_format:Y-m-d'],
                'expiry_unknown' => ['nullable', 'boolean'], 'best_before_unknown' => ['nullable', 'boolean'],
                'serials' => ['nullable', 'string', 'max:20000'], 'units_per_pallet' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
                'original_label' => ['nullable', 'string', 'max:191'],
                'pallet_count' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
                'peak_quantities' => ['nullable', 'string', 'max:240'],
                'evidence' => ['nullable', 'file', 'mimes:jpeg,png,pdf', 'max:10240'],
            ],
            'decide' => [
                'line_id' => $integer, 'outcome' => ['required', Rule::in(['accept', 'hold', 'reject'])],
                'location_id' => ['nullable', 'integer', 'min:1'], 'reason' => $reason,
            ],
            'communicate' => ['visibility' => ['required', Rule::in(['internal', 'client'])], 'reason' => $reason],
            'client_decision' => ['outcome' => ['required', Rule::in(['approved', 'declined'])], 'reason' => $reason],
            default => abort(404),
        };
        $data = $request->validate(['operation_key' => ['required', 'uuid'], ...$rules]);
        unset($data['evidence']);
        $this->workflow->execute($request->user(), $returnCase, $action, $data, $request->file('evidence'));

        return to_route('returns.show', $returnCase)->with('status', 'Actuación registrada.');
    }

    public function evidence(Request $request, ReturnCase $returnCase, ReturnLine $line): StreamedResponse
    {
        $this->access->authorize($request->user(), $returnCase->client_id, $returnCase->warehouse_id);
        abort_unless($line->return_case_id === $returnCase->id && $line->evidence_path, 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($line->evidence_path), 404);

        return $disk->download($line->evidence_path, basename($line->evidence_path), [
            'Content-Type' => $line->evidence_mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
