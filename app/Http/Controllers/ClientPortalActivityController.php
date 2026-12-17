<?php

namespace App\Http\Controllers;

use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Support\ClientPortalActivity;
use App\Support\TodayDashboard;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ClientPortalActivityController extends Controller
{
    public function index(Request $request): View
    {
        $actor = $request->user();
        [$from, $to] = $this->period();
        $shipments = TodayDashboard::ordersFor($actor)->where('shipped_at', '>=', $from->utc())
            ->where('shipped_at', '<', $to->utc())->count();
        $receipts = GoodsReceipt::query()->where('client_id', $actor->client_id)
            ->where('status', GoodsReceipt::STATUS_CONFIRMED)
            ->where('confirmed_at', '>=', $from->utc())->where('confirmed_at', '<', $to->utc())->count();
        $incidents = ClientPortalActivity::incidents($actor->client_id)->where('received_at', '>=', $from->toDateString())
            ->where('received_at', '<', $to->toDateString())->count();

        return view('client.portal.activity', [
            'from' => $from, 'lastDay' => $to->subDay(), 'shipments' => $shipments, 'receipts' => $receipts, 'incidents' => $incidents,
        ]);
    }

    public function movements(Request $request): BinaryFileResponse
    {
        [$from, $to] = $this->period();
        $rows = ClientPortalActivity::movements($request->user()->client_id)->where('effective_at', '>=', $from->utc())
            ->where('effective_at', '<', $to->utc())->select(['id', 'movement_type', 'sku', 'lot', 'units_delta', 'effective_at'])
            ->lazyById(500);
        $path = tempnam(sys_get_temp_dir(), 'movimientos_xlsx_');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Movimientos');
        $writer->addRow(Row::fromValues(['Fecha y hora Madrid', 'Movimiento', 'SKU', 'Lote', 'Variación de unidades']));

        foreach ($rows as $movement) {
            $writer->addRow(new Row([
                new StringCell($movement->effective_at->timezone(TodayDashboard::TIMEZONE)->format('d/m/Y H:i'), null),
                new StringCell($movement->movement_type === InventoryMovement::RECEIPT ? 'Entrada' : 'Salida', null),
                new StringCell((string) $movement->sku, null),
                new StringCell((string) $movement->lot, null),
                new NumericCell((int) $movement->units_delta, null),
            ]));
        }
        $writer->close();

        return response()->download($path, 'movimientos-'.$from->toDateString().'.xlsx')->deleteFileAfterSend(true);
    }

    private function period(): array
    {
        $today = CarbonImmutable::today(TodayDashboard::TIMEZONE);

        return [$today->subDays(29), $today->addDay()];
    }
}
