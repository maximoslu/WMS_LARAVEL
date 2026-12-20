<?php

namespace App\Http\Controllers;

use App\Models\GoodsDispatch;
use App\Models\LogisticUnit;
use App\Models\OrderProcessVersion;
use App\Services\Stock\CrossDocking;
use App\Services\Stock\OrderProcesses;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class OrderProcessController extends Controller
{
    public function __construct(private readonly OrderProcesses $processes, private readonly CrossDocking $crossDocking) {}

    public function publish(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'client_id' => ['required', 'integer', 'min:1'], 'warehouse_id' => ['required', 'integer', 'min:1'],
            'template' => ['required', Rule::in(array_keys(OrderProcesses::TEMPLATES))],
            'steps' => ['sometimes', 'array'], 'steps.*' => ['distinct', Rule::in(array_keys(OrderProcesses::STEPS))],
        ]);
        $version = $this->processes->publish($request->user(), (int) $data['client_id'], (int) $data['warehouse_id'],
            $data['template'], $data['steps'] ?? []);

        return $this->board($version->client_id, $version->warehouse_id)->with('status', 'Versión '.$version->version.' publicada.');
    }

    public function assign(Request $request): RedirectResponse
    {
        $data = $request->validate(['version_id' => ['required', 'integer', 'min:1'], 'order_id' => ['required', 'integer', 'min:1']]);
        $version = OrderProcessVersion::query()->findOrFail($data['version_id']);
        $this->processes->assign($request->user(), $version, (int) $data['order_id']);

        return $this->board($version->client_id, $version->warehouse_id)->with('status', 'Versión fijada en el pedido.');
    }

    public function link(Request $request, int $order): RedirectResponse
    {
        $data = $request->validate([
            'line_id' => ['required', 'integer', 'min:1'], 'movement_id' => ['required', 'integer', 'min:1'],
            'quantity_units' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'operation_key' => ['required_with:quantity_units,pallet_code', 'nullable', 'uuid'],
            'pallet_code' => ['nullable', 'string', 'max:40', 'regex:/\A'.LogisticUnit::CODE_PATTERN.'\z/i'],
        ]);
        $this->crossDocking->link($request->user(), $order, (int) $data['line_id'], (int) $data['movement_id'],
            isset($data['quantity_units']) ? (int) $data['quantity_units'] : null, $data['operation_key'] ?? null, $data['pallet_code'] ?? null);
        $profile = $this->processes->assignment($order);

        return $this->board($profile->client_id, $profile->warehouse_id)->with('status', 'Entrada vinculada y mercancía reservada.');
    }

    public function release(Request $request, int $order): RedirectResponse
    {
        $data = $request->validate(['operator_id' => ['required', 'integer', 'min:1'], 'operation_key' => ['required', 'uuid']]);
        $run = $this->crossDocking->release($request->user(), $order, (int) $data['operator_id'], $data['operation_key']);

        return $this->board($run->task->client_id, $run->task->warehouse_id)->with('status', 'Preparación de cross-docking asignada a PDA.');
    }

    public function check(Request $request, GoodsDispatch $goodsDispatch): RedirectResponse
    {
        $data = $request->validate([
            'step' => ['required', Rule::in(array_keys(OrderProcesses::STEPS))], 'load' => ['required', 'size:64'],
            'evidence' => ['required', 'string', 'max:500'], 'weight_g' => ['required_if:step,weighing', 'nullable', 'integer', 'min:1', 'max:2147483647'],
        ]);
        $this->processes->checkStep($request->user(), $goodsDispatch->id, $data);

        return to_route('dispatches.show', $goodsDispatch)->with('status', 'Comprobación de proceso registrada.');
    }

    private function board(int $client, int $warehouse): RedirectResponse
    {
        return to_route('picking.index', ['scope' => $client.':'.$warehouse, 'stage' => 'processes']);
    }
}
