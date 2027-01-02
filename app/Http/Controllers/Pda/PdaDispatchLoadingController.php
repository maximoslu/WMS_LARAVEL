<?php

namespace App\Http\Controllers\Pda;

use App\Http\Controllers\Controller;
use App\Models\DispatchManifest;
use App\Models\GoodsDispatch;
use App\Services\GoodsDispatches\DispatchManifestWorkflow;
use App\Services\MerchandiseRequests\MerchandiseRequestFulfillmentService;
use App\Services\Pda\PdaIdentity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class PdaDispatchLoadingController extends Controller
{
    public function __construct(
        private readonly PdaIdentity $identity,
        private readonly DispatchManifestWorkflow $workflow,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        try {
            $context = $this->identity->context($request);
        } catch (HttpExceptionInterface $error) {
            if ($error->getStatusCode() !== 401) {
                throw $error;
            }

            return to_route('pda.terminal');
        }
        $manifests = $this->scope($context)->with('transportService')
            ->withCount(['units', 'units as verified_count' => fn ($query) => $query->whereNotNull('dispatch_manifest_units.verified_at')])
            ->whereHas('shipments')->whereNull('signed_at')->orderBy('departure_date')->paginate(20);

        return view('dispatch-manifests.pda', ['manifests' => $manifests, 'manifest' => null]);
    }

    public function show(Request $request, int $manifest, MerchandiseRequestFulfillmentService $fulfillment): View
    {
        $context = $this->identity->context($request);
        $record = $this->scope($context)->with([
            'transportService', 'shipments.units', 'shipments.dispatch',
            'shipments.dispatch.lines.stockPallet', 'shipments.dispatch.lines.allocations.stockPallet',
        ])
            ->findOrFail($manifest);
        $progress = [];
        if (! $context['user']->isWarehouseOperator()) {
            $record->load('shipments.dispatch.merchandiseRequest');
            foreach ($record->shipments as $shipment) {
                $dispatch = $shipment->dispatch;
                $order = $dispatch->merchandiseRequest;
                $clientId = (int) $context['client_id'];
                if ($order === null || (int) $dispatch->client_id !== $clientId || (int) $order->client_id !== $clientId) {
                    continue;
                }

                $departed = in_array($dispatch->status, [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED], true);
                $summary = $fulfillment->summary($order, $departed ? null : $dispatch);
                $progress[$shipment->id] = [
                    'reference' => $order->referenceCode(),
                    'served' => $summary['served_units'],
                    'current' => $summary['current_units'],
                    'pending' => $summary['pending_units_after_current'],
                ];
            }
        }

        return view('dispatch-manifests.pda', ['manifest' => $record, 'progress' => $progress]);
    }

    public function scan(Request $request, int $manifest): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:120']]);
        $message = DB::transaction(function () use ($request, $manifest, $data): string {
            $context = $this->identity->context($request, lock: true);

            return $this->workflow->scan($this->scope($context)->findOrFail($manifest), $data['code'], $context['user'], $context['device']);
        }, 3);

        return to_route('pda.dispatch-loading.show', $manifest)->with('status', $message);
    }

    public function sign(Request $request, int $manifest): RedirectResponse
    {
        $data = $request->validate(['signed_name' => ['required', 'string', 'max:120'], 'attestation' => ['accepted']]);
        DB::transaction(function () use ($request, $manifest, $data): void {
            $context = $this->identity->context($request, lock: true);
            $this->workflow->sign($this->scope($context)->findOrFail($manifest), $data['signed_name'], $context['user'], 'pda');
        }, 3);

        return to_route('pda.dispatch-loading.show', $manifest)->with('status', 'Carga firmada.');
    }

    private function scope(array $context): Builder
    {
        return DispatchManifest::query()->where('client_id', $context['client_id'])->where('warehouse_id', $context['warehouse_id']);
    }
}
