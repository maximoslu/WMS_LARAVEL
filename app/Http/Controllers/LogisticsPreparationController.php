<?php

namespace App\Http\Controllers;

use App\Models\LogisticUnit;
use App\Models\MerchandiseRequest;
use App\Services\Logistics\PalletPreparationAuthorization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class LogisticsPreparationController extends Controller
{
    public function store(Request $request, MerchandiseRequest $merchandiseRequest, PalletPreparationAuthorization $authorization): RedirectResponse
    {
        $data = $request->validate([
            'line_id' => ['required', 'integer', 'min:1'],
            'warehouse_id' => ['required', 'integer', 'min:1'],
            'pallet_codes' => ['required', 'string', 'max:3500'],
            'reason' => ['required', 'string', 'max:500'],
            'operation_key' => ['required', 'uuid'],
            'manual_units' => ['nullable', 'integer', 'between:1,2147483647'],
        ]);
        $codes = preg_split('/[\s,]+/', mb_strtoupper($data['pallet_codes']), -1, PREG_SPLIT_NO_EMPTY);
        if (array_filter($codes, fn (string $code): bool => ! preg_match('/\A'.LogisticUnit::CODE_PATTERN.'\z/', $code))) {
            return back()->withInput()->withErrors(['pallet_codes' => 'Indica las matrículas de almacén separadas por espacios o comas.']);
        }

        $authorization->authorize($request->user(), $merchandiseRequest, (int) $data['line_id'],
            (int) $data['warehouse_id'], $codes, $data['reason'], $data['operation_key'],
            isset($data['manual_units']) ? (int) $data['manual_units'] : null,
        );

        return to_route('merchandise-requests.show', $merchandiseRequest)->with('status', 'Preparación autorizada y palés reservados.');
    }
}
