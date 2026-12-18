<?php

namespace App\Http\Controllers;

use App\Models\DispatchManifest;
use App\Models\DispatchManifestShipment;
use App\Models\GoodsDispatch;
use App\Services\GoodsDispatches\DispatchSimulations;
use App\Services\OperationalTasks\TaskAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class DispatchSimulationController extends Controller
{
    public function __construct(private readonly TaskAccess $access, private readonly DispatchSimulations $simulations) {}

    public function show(Request $request, DispatchManifest $manifest, int $dispatch): Response
    {
        $shipment = $this->shipment($request, $manifest, $dispatch);
        $profile = $this->simulations->profile($manifest);
        abort_unless($this->simulations->available($profile), 404);
        $label = $profile['carrier_label'] ? $this->simulations->carrierLabel($shipment->dispatch) : null;
        $notices = $this->simulations->notices($shipment, $profile);
        $contacts = $profile['notice_events'] !== [] ? $this->simulations->noticeContacts($manifest->client_id, $profile) : collect();

        return response()->view('dispatch-manifests.simulation', compact('manifest', 'shipment', 'profile', 'label', 'notices', 'contacts'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function label(Request $request, DispatchManifest $manifest, int $dispatch): Response
    {
        $shipment = $this->shipment($request, $manifest, $dispatch);
        abort_unless($this->simulations->profile($manifest)['carrier_label'], 404);
        $label = $this->simulations->carrierLabel($shipment->dispatch);
        abort_if($label === null, 404);

        return response("SIMULACIÓN · NO VÁLIDA PARA TRANSPORTE\n{$label->tracking}\n{$shipment->dispatch->dispatchNumber()}\n")
            ->header('Content-Type', 'text/plain; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="etiqueta-lab-'.$dispatch.'.txt"')
            ->header('Cache-Control', 'private, no-store');
    }

    private function shipment(Request $request, DispatchManifest $manifest, int $dispatch): DispatchManifestShipment
    {
        $actor = $this->access->actor($request->user());
        abort_unless($this->access->allows($actor, $manifest->client_id, $manifest->warehouse_id), 404);

        return $manifest->shipments()->where('goods_dispatch_id', $dispatch)
            ->whereHas('dispatch', fn ($query) => $query->where('client_id', $manifest->client_id)
                ->whereNotIn('status', [GoodsDispatch::STATUS_DRAFT, GoodsDispatch::STATUS_CANCELLED]))
            ->with('dispatch')->firstOrFail();
    }
}
