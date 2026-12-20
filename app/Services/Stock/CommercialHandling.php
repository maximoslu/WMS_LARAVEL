<?php

namespace App\Services\Stock;

use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Services\Logistics\ClientLogisticsProfile;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class CommercialHandling
{
    public function guardPreparation(MerchandiseRequest $order): void
    {
        $order->loadMissing('client');
        if ($order->status !== MerchandiseRequest::STATUS_PENDING || $order->client->logistics_preparation === null
            || $order->client->allowsUnitStockDeficit()) {
            return;
        }
        $order->loadMissing('lines.item');
        $profiles = app(ClientLogisticsProfile::class);
        foreach ($order->lines as $line) {
            $profile = $profiles->resolve($order->client, $line->item);
            $rules = $profile['preparation'];
            $wholePallets = $profile['merchandise']['mode'] !== 'units'
                && (in_array($rules['rule'], ['whole_pallets', 'round_up', 'round_down'], true) || ! $rules['allow_fractioning']);
            $this->check(! $wholePallets || $line->logistics_authorization !== null,
                'El perfil del cliente exige autorizar y reservar los palés completos antes de preparar.');
        }
    }

    public function guardDeparture(GoodsDispatch $dispatch): void
    {
        if (! $dispatch->merchandise_request_id) {
            return;
        }

        $dispatch->loadMissing(['lines.allocations.stockPallet.location', 'lines.stockPallet.location', 'merchandiseRequest.lines']);
        $this->guardPreparation($dispatch->merchandiseRequest);
        foreach ($dispatch->merchandiseRequest->lines->whereNotNull('logistics_authorization') as $source) {
            if (! isset($source->logistics_authorization['pallets'][0]['quantity_units'])) {
                continue;
            }
            $lines = $dispatch->lines->where('source_request_line_id', $source->id);
            $current = (int) $lines->sum(fn (GoodsDispatchLine $line) => $line->loadedUnitsTotal());
            if ($current === 0) {
                continue;
            }
            $shipped = GoodsDispatchLine::query()->where('source_request_line_id', $source->id)
                ->where('goods_dispatch_id', '<>', $dispatch->id)
                ->whereHas('dispatch', fn ($query) => $query->whereNotNull('stock_applied_at')->where('status', '<>', GoodsDispatch::STATUS_CANCELLED))
                ->with('allocations')->get()->sum(fn (GoodsDispatchLine $line) => $line->loadedUnitsTotal());
            $this->check($shipped === 0 && $current === $source->fulfillmentTargetUnits(), 'Carga juntos los palés autorizados de esta línea una sola vez.');
            $this->check($this->actualPallets($lines) === $this->expectedPallets($source),
                'Coteja las partidas, tamaños, matrículas y palés completos autorizados. No se admiten fracciones.');
        }
    }

    private function actualPallets(Collection $lines): array
    {
        $actual = [];
        foreach ($lines->filter(fn ($line) => $line->loadedUnitsTotal() > 0) as $line) {
            $allocations = $line->loadingAllocations();
            if ($allocations->isEmpty()) {
                $this->check($line->stock_pallet_id && $line->loadedPallets() > 0 && $line->loadedPartialUnits() === 0 && $line->loadedPeaks() === 0,
                    'Selecciona la partida de cada palé completo.');
                $this->addPallets($actual, $line->stock_pallet_id, (int) $line->units_per_pallet, $line->loadedPallets(), []);

                continue;
            }
            foreach ($allocations as $allocation) {
                $this->check($allocation->stock_pallet_id && $allocation->loaded_pallets > 0
                    && $allocation->loadedPartialUnits() === 0 && $allocation->selectedPeakUnitsByIndex() === [],
                    'No cargues unidades sueltas ni picos con esta autorización.');
                $this->addPallets($actual, $allocation->stock_pallet_id, $allocation->actualUnitsPerPallet(),
                    (int) $allocation->loaded_pallets, $allocation->logistic_unit_codes ?? []);
            }
        }
        ksort($actual);

        return $actual;
    }

    private function expectedPallets(MerchandiseRequestLine $line): array
    {
        $expected = [];
        foreach ($line->logistics_authorization['pallets'] as $entry) {
            $this->addPallets($expected, $entry['stock_pallet_id'], $entry['quantity_units'], 1, [$entry['code']]);
        }
        ksort($expected);

        return $expected;
    }

    private function addPallets(array &$map, int $batch, int $size, int $pallets, array $codes): void
    {
        $key = $batch.':'.$size;
        $map[$key] ??= ['pallets' => 0, 'codes' => []];
        $map[$key]['pallets'] += $pallets;
        $map[$key]['codes'] = [...$map[$key]['codes'], ...$codes];
        sort($map[$key]['codes'], SORT_STRING);
    }

    private function check(bool $valid, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['handling' => $message]);
        }
    }
}
