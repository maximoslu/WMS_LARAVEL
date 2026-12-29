<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\InboundNoticeAlert;
use App\Models\Role;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\InboundNoticeAlerts;
use App\Services\GoodsReceipts\InboundNotices;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class InboundNoticeAlertController extends Controller
{
    public function index(Request $request, InboundNoticeAlerts $alerts, InboundNotices $notices): View
    {
        $data = $request->validate([
            'client_id' => ['nullable', 'integer', 'min:1'],
            'warehouse_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(['active', 'acknowledged', 'resolved', 'all'])],
        ]);
        $filters = [
            'client_id' => isset($data['client_id']) ? (int) $data['client_id'] : null,
            'warehouse_id' => isset($data['warehouse_id']) ? (int) $data['warehouse_id'] : null,
            'status' => $data['status'] ?? 'active',
        ];

        $query = $alerts->visible($request->user())
            ->when($filters['status'] === 'active', fn (Builder $alerts) => $alerts->whereNull('resolved_at'))
            ->when($filters['status'] === 'acknowledged', fn (Builder $alerts) => $alerts->whereNull('resolved_at')->whereNotNull('acknowledged_at'))
            ->when($filters['status'] === 'resolved', fn (Builder $alerts) => $alerts->whereNotNull('resolved_at'))
            ->whereHas('notice', fn (Builder $notice) => $notice
                ->when($filters['client_id'] !== null, fn (Builder $scope) => $scope->where('client_id', $filters['client_id']))
                ->when($filters['warehouse_id'] !== null, fn (Builder $scope) => $scope->where('warehouse_id', $filters['warehouse_id'])));

        $visibleNotices = $notices->visible($request->user());

        return view('inbound-notices.alerts.index', [
            'alerts' => $query->with(['notice.client', 'notice.warehouse', 'acknowledgedBy:id,name'])
                ->orderByRaw('CASE WHEN priority = ? THEN 0 ELSE 1 END', [InboundNoticeAlert::OVERDUE])
                ->orderBy('expected_on')->orderBy('id')->paginate(25)->withQueryString(),
            'clients' => Client::query()->whereIn('id', (clone $visibleNotices)->select('inbound_notices.client_id'))->orderBy('name')->get(),
            'warehouses' => Warehouse::query()->whereIn('id', $visibleNotices->select('inbound_notices.warehouse_id'))->orderBy('name')->get(),
            'filters' => $filters,
        ]);
    }

    public function show(Request $request, InboundNoticeAlert $alert, InboundNoticeAlerts $alerts): View
    {
        $visible = $alerts->visible($request->user())->with(['notice.client', 'notice.warehouse', 'acknowledgedBy:id,name'])->findOrFail($alert->id);

        return view('inbound-notices.alerts.show', [
            'alert' => $visible,
            'history' => $visible->history()->latest('occurred_at')->latest('id')->paginate(15, pageName: 'historial'),
            'canReview' => $request->user()->canAccessRole(Role::ADMINISTRACION),
        ]);
    }

    public function review(Request $request, InboundNoticeAlert $alert, InboundNoticeAlerts $alerts): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['acknowledge', 'check'])]]);
        $current = $alerts->review($request->user(), $alert, $data['action'] === 'acknowledge');
        $message = match (true) {
            $current->resolved_at !== null => 'La condición de la alerta ha desaparecido.',
            $data['action'] === 'acknowledge' => 'Alerta reconocida. El aviso conserva sus unidades pendientes.',
            default => 'El aviso sigue en fecha de alerta y tiene unidades pendientes.',
        };

        return redirect()->route('inbound-notices.alerts.show', $current)->with('status', $message);
    }
}
