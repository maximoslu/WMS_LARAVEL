<?php

namespace App\Http\Controllers\Traceability;

use App\Http\Controllers\Controller;
use App\Models\LogisticUnit;
use App\Models\Role;
use App\Models\StockPallet;
use App\Services\Stock\LogisticUnits;
use App\Services\Stock\StockSerials;
use App\Support\Stock\LogisticBarcode;
use App\Support\Stock\StockPhysicalComposition;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LogisticUnitController extends Controller
{
    public function batch(StockPallet $stockPallet): View
    {
        $stockPallet->load(['client', 'item', 'location.warehouse', 'logisticUnits' => fn ($query) => $query->latest('id')]);

        return view('traceability.logistic-units.batch', [
            'batch' => $stockPallet,
            'composition' => StockPhysicalComposition::fromStockPallet($stockPallet),
        ]);
    }

    public function issue(Request $request, StockPallet $stockPallet, LogisticUnits $units): RedirectResponse
    {
        $data = $request->validate([
            'operation_key' => ['required', 'uuid'],
            'composition_reference' => ['required', 'regex:/\A[0-9a-f]{64}\z/'],
            'slot' => ['required', 'integer', 'min:0', 'max:'.StockPallet::MAX_PEAK_COLUMNS],
            'serials' => ['nullable', 'string', 'max:120000'],
            'observed' => ['accepted'],
        ]);
        $unit = $units->issue($stockPallet, (int) $data['slot'], StockSerials::parse($data['serials'] ?? null, 'serials'),
            $data['operation_key'], $request->user(), $data['composition_reference']);

        return redirect()->route('traceability.logistic-units.show', $unit)->with('status', 'Matrícula registrada.');
    }

    public function regroup(Request $request, StockPallet $stockPallet, LogisticUnits $units): RedirectResponse
    {
        $data = $request->validate([
            'operation_key' => ['required', 'uuid'],
            'action' => ['required', 'in:group,split,split_piece'],
            'codes' => ['required', 'array', 'min:1', 'max:100'],
            'codes.*' => ['required', 'string', 'distinct', 'regex:/\A'.LogisticUnit::CODE_PATTERN.'\z/'],
            'first_quantity' => ['exclude_unless:action,split_piece', 'required', 'integer', 'min:1'],
            'first_serials' => ['nullable', 'string', 'max:120000'],
        ]);
        if ($data['action'] === 'split_piece') {
            if (count($data['codes']) !== 1) {
                throw ValidationException::withMessages(['codes' => 'Selecciona una sola matrícula para dividir su contenido.']);
            }
            $units->splitPiece($stockPallet, $data['codes'][0], (int) $data['first_quantity'],
                StockSerials::parse($data['first_serials'] ?? null, 'first_serials'), $data['operation_key'], $request->user());
        } else {
            $units->regroup($stockPallet, $data['codes'], $data['action'] === 'split', $data['operation_key'], $request->user());
        }

        return redirect()->route('stock.logistic-units.index', $stockPallet)->with('status', 'Composición logística actualizada.');
    }

    public function show(Request $request, LogisticUnit $logisticUnit): View
    {
        $this->authorizeUnit($request, $logisticUnit);
        $logisticUnit->load(['client', 'stockPallet.location.warehouse', 'events' => fn ($query) => $query->latest('id')]);

        return view('traceability.logistic-units.show', ['unit' => $logisticUnit]);
    }

    public function label(Request $request, LogisticUnit $logisticUnit): View
    {
        $this->authorizeUnit($request, $logisticUnit);
        abort_unless($logisticUnit->status === LogisticUnit::ACTIVE, 409);

        return view('traceability.logistic-units.label', [
            'unit' => $logisticUnit->load('client'),
            'barcode' => LogisticBarcode::svg($logisticUnit->code),
        ]);
    }

    private function authorizeUnit(Request $request, LogisticUnit $unit): void
    {
        $user = $request->user();
        abort_unless($user->canAccessRole(Role::ALMACEN) || ($user->hasRole(Role::CLIENTE)
            && (int) $user->client_id === (int) $unit->client_id), 404);
    }
}
