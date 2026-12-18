<?php

namespace App\Http\Controllers;

use App\Services\Pda\PdaIdentity;
use App\Services\Stock\PdaPickingReplenishment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class PdaPickingReplenishmentController extends Controller
{
    public function __construct(private readonly PdaIdentity $identity, private readonly PdaPickingReplenishment $replenishment) {}

    public function index(Request $request): View
    {
        $scope = $this->identity->context($request);
        $jobs = $this->replenishment->visible($scope)->whereNull('closed_at')->with('rule.item')->latest('started_at')->orderBy('id')->paginate(20);

        return view('picking.pda-replenishment', compact('jobs'));
    }

    public function show(Request $request, int $job): View
    {
        $scope = $this->identity->context($request);
        $record = $this->replenishment->visible($scope)->with(['rule.item', 'rule.reserve.warehouse', 'rule.picking.warehouse', 'batch'])->findOrFail($job);

        return view('picking.pda-replenishment', compact('record') + ['deviceId' => $scope['device']->id]);
    }

    public function execute(Request $request, int $job): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:start,confirm,incident'],
            'operation_key' => ['required', 'uuid'],
            'location' => ['required_unless:action,incident', 'nullable', 'string', 'max:120'],
            'sku' => ['required_if:action,start', 'nullable', 'string', 'max:191'],
            'lot' => ['nullable', 'string', 'max:191'],
            'quantity' => ['required_if:action,confirm', 'nullable', 'integer', 'min:1', 'max:2147483647'],
            'reason' => ['required_if:action,incident', 'nullable', 'string', 'max:500'],
        ]);
        $notice = DB::transaction(fn () => $this->replenishment->execute($this->identity->context($request, lock: true), $job, $data), 3);

        return to_route('pda.replenishments.show', $job)->with('status', $notice);
    }
}
