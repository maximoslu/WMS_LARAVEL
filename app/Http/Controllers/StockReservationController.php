<?php

namespace App\Http\Controllers;

use App\Models\MerchandiseRequest;
use App\Services\Stock\StockReservations;
use App\Services\Stock\StockSerials;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class StockReservationController extends Controller
{
    public function store(Request $request, MerchandiseRequest $merchandiseRequest, StockReservations $reservations): RedirectResponse
    {
        $data = $request->validate([
            'line_id' => ['required', 'integer', 'min:1'],
            'batch_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['required', 'integer', 'between:0,2147483647'],
            'operation_key' => ['required', 'uuid'],
            'reservation_id' => ['nullable', 'integer', 'min:1'],
            'logistic_unit_id' => ['nullable', 'integer', 'min:1'],
            'serials' => ['nullable', 'string', 'max:50000'],
            'expires_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $reservations->revise(
            $merchandiseRequest, (int) $data['line_id'], (int) $data['batch_id'], (int) $data['quantity'],
            $data['operation_key'], $request->user(),
            reservationId: isset($data['reservation_id']) ? (int) $data['reservation_id'] : null,
            logisticUnitId: isset($data['logistic_unit_id']) ? (int) $data['logistic_unit_id'] : null,
            serials: StockSerials::parse($data['serials'] ?? null, 'reservation'),
            expiresAt: isset($data['expires_at']) ? Carbon::parse($data['expires_at'], 'Europe/Madrid')->setTimezone(config('app.timezone')) : null,
            reason: $data['reason'] ?? null,
        );

        return to_route('merchandise-requests.show', $merchandiseRequest)->with('status', 'Reserva actualizada.');
    }
}
