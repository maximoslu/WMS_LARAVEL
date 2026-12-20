<?php

namespace App\Http\Controllers;

use App\Models\ClientDeliveryRecipient;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\Warehouse;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\Stock\GuidedDispatchPreparation;
use App\Services\Stock\PackingRecipientChecks;
use App\Services\Stock\PackingStation;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class PackingController extends Controller
{
    public function __construct(private readonly PackingStation $packing, private readonly TaskAccess $access) {}

    public function index(Request $request)
    {
        $actor = $this->access->actor($request->user());
        $scopes = DB::table('warehouses as w')->join('clients as c', 'c.id', '=', 'w.client_id')
            ->where('w.active', true)->where('c.active', true)->orderBy('w.name')
            ->get(['w.id', 'w.name', 'w.client_id', 'c.name as client_name'])
            ->filter(fn ($scope) => $this->access->allows($actor, $scope->client_id, $scope->id));
        $scope = $request->filled('warehouse') ? $scopes->firstWhere('id', $request->integer('warehouse')) : $scopes->first();
        abort_if($request->filled('warehouse') && $scope === null, 404);
        $profile = $scope ? $this->packing->profile($scope->client_id, $scope->id) : null;
        $jobs = $scope ? DB::table('packing_jobs as j')
            ->where('j.client_id', $scope->client_id)->where('j.warehouse_id', $scope->id)
            ->orderByRaw("CASE j.state WHEN 'pending' THEN 0 WHEN 'packed' THEN 1 ELSE 2 END")
            ->orderByDesc('j.id')->paginate(24, ['j.*'])->withQueryString() : null;
        $orders = $jobs ? MerchandiseRequest::query()->whereKey($jobs->getCollection()->pluck('merchandise_request_id')->all())->get()->keyBy('id') : collect();

        $recipients = $scope && $actor->canAccessRole(Role::ADMINISTRACION) && PackingRecipientChecks::enabled()
            ? ClientDeliveryRecipient::query()->where('client_id', $scope->client_id)->orderBy('name')->get()
            : collect();
        $recipientRules = $recipients->isNotEmpty()
            ? DB::table('packing_recipient_rules')->where('warehouse_id', $scope->id)
                ->whereIn('client_delivery_recipient_id', $recipients->modelKeys())->get()->keyBy('client_delivery_recipient_id')
            : collect();

        return response()->view('packing.index', compact('scopes', 'scope', 'profile', 'jobs', 'orders', 'recipients', 'recipientRules'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function configure(Request $request, int $warehouse)
    {
        $actor = $this->access->actor($request->user());
        $site = Warehouse::query()->findOrFail($warehouse);
        abort_unless($actor->canAccessRole(Role::ADMINISTRACION)
            && $site->client_id && $this->access->allows($actor, $site->client_id, $site->id), 404);
        $data = $request->validate(['enabled' => ['required', 'boolean'], 'instructions' => ['nullable', 'string', 'max:4000']]);
        DB::table('packing_profiles')->upsert([[
            'client_id' => $site->client_id, 'warehouse_id' => $site->id,
            'enabled' => $request->boolean('enabled'), 'instructions' => $data['instructions'] ?? null,
        ]], ['client_id', 'warehouse_id'], ['enabled', 'instructions']);

        return to_route('packing.index', ['warehouse' => $warehouse])->with('packing_status', 'Configuración guardada.');
    }

    public function configureRecipient(Request $request, Warehouse $warehouse, PackingRecipientChecks $checks)
    {
        $data = $request->validate([
            'recipient_id' => ['required', 'integer', 'min:1'],
            'channel' => ['required', Rule::in(['b2b', 'fba'])],
            'label_prefix' => ['required', 'string', 'max:32', 'regex:/\A[A-Za-z0-9][A-Za-z0-9._-]*\z/'],
            'packaging' => ['sometimes', 'array'], 'packaging.*' => ['distinct', Rule::in(array_keys(PackingStation::PACKAGING))],
            'maximum' => ['sometimes', 'array:weight_g,length_mm,width_mm,height_mm'],
            'maximum.*' => ['nullable', 'integer', 'between:1,10000000'],
        ]);
        $checks->configure($request->user(), $warehouse, (int) $data['recipient_id'], [
            'channel' => $data['channel'], 'label_prefix' => strtoupper($data['label_prefix']),
            'packaging' => $data['packaging'] ?? [], 'maximum' => array_filter($data['maximum'] ?? []),
        ]);

        return to_route('packing.index', ['warehouse' => $warehouse->id])->with('packing_status', 'Regla de destinatario guardada.');
    }

    public function verifyRecipient(Request $request, int $job, int $parcel, PackingRecipientChecks $checks)
    {
        $data = $request->validate([
            'internal_code' => ['required', 'string', 'max:120'], 'label' => ['required', 'string', 'max:120'],
            'packaging' => ['required', Rule::in(array_keys(PackingStation::PACKAGING))],
            'weight_g' => ['required', 'integer', 'between:1,10000000'],
            'length_mm' => ['required', 'integer', 'between:1,12000'], 'width_mm' => ['required', 'integer', 'between:1,12000'],
            'height_mm' => ['required', 'integer', 'between:1,12000'],
        ]);
        $checks->verify($request->user(), $job, $parcel, $data);

        return to_route('packing.show', $job)->with('packing_status', 'Etiqueta y medidas cotejadas.');
    }

    public function show(Request $request, int $job, PackingRecipientChecks $checks)
    {
        $record = $this->packing->job($request->user(), $job);
        $order = MerchandiseRequest::query()->findOrFail($record->merchandise_request_id);

        $parcels = $this->packing->parcels($job);
        $recipientPolicy = $checks->policy($order, $record);

        return response()->view('packing.show', [
            'recipientPolicy' => $recipientPolicy,
            'recipientChecks' => $recipientPolicy ? DB::table('packing_recipient_checks')
                ->whereIn('packing_parcel_id', array_column($parcels, 'id'))->get()->keyBy('packing_parcel_id') : collect(),
            'job' => $record, 'order' => $order, 'warehouse' => Warehouse::findOrFail($record->warehouse_id),
            'lines' => $this->packing->decode($record->lines), 'remaining' => $this->packing->remaining($record),
            'parcels' => $parcels, 'types' => PackingStation::PACKAGING,
            'guided' => $this->packing->guidedPreparation($record),
            'canReopen' => $this->access->actor($request->user())->canAccessRole(Role::ADMINISTRACION),
            'enabled' => $this->packing->profile($record->client_id, $record->warehouse_id)?->enabled,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function add(Request $request, int $job)
    {
        $data = $request->validate([
            'operation_key' => ['required', 'uuid'], 'packaging' => ['required', Rule::in(array_keys(PackingStation::PACKAGING))],
            'weight_g' => ['required', 'integer', 'min:1', 'max:10000000'],
            'length_mm' => ['required', 'integer', 'min:1', 'max:12000'],
            'width_mm' => ['required', 'integer', 'min:1', 'max:12000'],
            'height_mm' => ['required', 'integer', 'min:1', 'max:12000'],
            'contents' => ['required', 'array', 'max:500'], 'contents.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'evidence' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png', 'max:512'],
        ]);
        $file = $request->file('evidence');
        $evidence = $file ? ['mime' => $file->getMimeType(), 'data' => base64_encode($file->get())] : null;
        $code = $this->packing->add($request->user(), $job,
            array_map(fn ($value) => is_numeric($value) ? (int) $value : $value, Arr::only($data, ['packaging', 'weight_g', 'length_mm', 'width_mm', 'height_mm'])),
            $data['contents'], $data['operation_key'], $evidence);

        return to_route('packing.show', $job)->with('packing_status', "Bulto $code registrado.");
    }

    public function advance(Request $request, int $job, GuidedDispatchPreparation $preparation)
    {
        $data = $request->validate(['action' => ['required', Rule::in(['confirm', 'handoff'])],
            'dispatch_id' => ['nullable', 'integer', 'min:1', 'prohibited_if:action,confirm']]);
        $actor = $request->user();
        $dispatch = isset($data['dispatch_id']) ? (int) $data['dispatch_id'] : null;

        DB::transaction(function () use ($actor, $job, $data, $dispatch, $preparation): void {
            if ($data['action'] === 'handoff') {
                $record = $this->packing->job($actor, $job);
                $guided = $this->packing->guidedPreparation($record);
                if ($guided && in_array($record->state, ['packed', 'handed'], true) && $record->goods_dispatch_id === null) {
                    abort_unless($dispatch === null || $dispatch === (int) $guided->goods_dispatch_id, 409);
                    $preparation->open($guided, $actor);
                    $dispatch = (int) $guided->newQuery()->whereKey($guided->id)->lockForUpdate()->value('goods_dispatch_id');
                }
            }

            $this->packing->advance($actor, $job, $data['action'], $dispatch);
        }, 3);

        return to_route('packing.show', $job)->with('packing_status', $data['action'] === 'confirm' ? 'Packing confirmado.' : 'Entrega a expedición registrada.');
    }

    public function reopen(Request $request, int $job)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000'], 'operation_key' => ['required', 'uuid']]);
        $this->packing->reopen($request->user(), $job, $data['reason'], strtolower($data['operation_key']));

        return to_route('packing.show', $job)->with('packing_status', 'Packing reabierto. Revisa los bultos antes de confirmar de nuevo.');
    }

    public function label(Request $request, int $job, int $parcel, PackingRecipientChecks $checks)
    {
        $record = $this->packing->job($request->user(), $job);
        $box = DB::table('packing_parcels')->where('packing_job_id', $job)->where('id', $parcel)->whereNull('voided_at')->firstOrFail();
        $order = MerchandiseRequest::query()->findOrFail($record->merchandise_request_id);

        if ($request->boolean('preview')) {
            return response()->view('packing.recipient-preview', ['parcel' => $box, 'order' => $order, 'job' => $record,
                'type' => PackingStation::PACKAGING[$box->packaging], 'preview' => $checks->preview($order, $record, $box),
            ])->header('Cache-Control', 'private, no-store');
        }

        return response()->view('packing.label', ['parcel' => $box, 'order' => $order, 'job' => $record,
            'type' => PackingStation::PACKAGING[$box->packaging],
            'recipientCheck' => DB::table('packing_recipient_checks')->where('packing_parcel_id', $parcel)->first(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function void(Request $request, int $job, int $parcel)
    {
        $this->packing->voidParcel($request->user(), $job, $parcel);

        return to_route('packing.show', $job)->with('packing_status', 'Bulto anulado. Sus unidades vuelven a quedar pendientes.');
    }

    public function evidence(Request $request, int $job, int $parcel)
    {
        $this->packing->job($request->user(), $job);
        $box = DB::table('packing_parcels')->where('packing_job_id', $job)->where('id', $parcel)->whereNotNull('evidence')->firstOrFail();

        return response(base64_decode($box->evidence, true), 200, [
            'Content-Type' => $box->evidence_mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
