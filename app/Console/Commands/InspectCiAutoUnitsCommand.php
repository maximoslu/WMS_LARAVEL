<?php

namespace App\Console\Commands;

use App\Services\Stock\CiAutoUnitConversionPlan;
use Illuminate\Console\Command;
use InvalidArgumentException;

final class InspectCiAutoUnitsCommand extends Command
{
    protected $signature = 'wms:ciauto-units:inspect {client : Identificador interno} {code : Código exacto} {--details : Incluye partidas y operaciones abiertas} {--include-deficits : Conserva y convierte saldos negativos}';

    protected $description = 'Simula en solo lectura el cambio de representación de las referencias P';

    public function handle(CiAutoUnitConversionPlan $conversion): int
    {
        $clientId = filter_var($this->argument('client'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($clientId === false) {
            $this->error('Indica un identificador interno positivo.');

            return self::INVALID;
        }

        try {
            $plan = $conversion->inspect($clientId, $this->argument('code'), (bool) $this->option('include-deficits'));
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::INVALID;
        }

        $report = $this->option('details') ? $plan : [
            'client_id' => $plan['client_id'],
            'client_code' => $plan['client_code'],
            'prefix' => $plan['prefix'],
            'totals' => $plan['totals'],
            'open_order_lines' => count($plan['open_orders']),
            'open_dispatch_lines' => count($plan['open_dispatches']),
            'open_receipt_lines' => count($plan['open_receipts']),
            'blocked_reasons' => collect($plan['batches'])->pluck('blocked_reason')->filter()->countBy()->all(),
            'fingerprint' => $plan['fingerprint'],
        ];
        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
