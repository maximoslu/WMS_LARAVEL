<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RecordClientExperienceOperation;
use App\Services\ClientExperience\ExperienceStatistics;
use App\Services\ClientPortal\OrderWorkbook;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ClientPortalOrderImportController extends Controller
{
    public function index(): View
    {
        return view('client.portal.order-import');
    }

    public function template(): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'pedidos_xlsx_');
        $writer = new Writer;
        $writer->openToFile($path);
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Pedidos');
        $sheet->setColumnWidth(24, 1, 2, 3, 4);
        $writer->addRow(Row::fromValues(OrderWorkbook::HEADERS, (new Style)->setFontBold()));
        $writer->close();

        return response()->download($path, 'plantilla-pedidos-maximo.xlsx')->deleteFileAfterSend(true);
    }

    public function preview(Request $request, OrderWorkbook $workbook): View
    {
        $request->validate(['workbook' => ['required', 'file', 'extensions:xlsx', 'max:2048']]);
        $actor = $request->user();
        $rows = $workbook->read($request->file('workbook')->getRealPath());
        $preview = $workbook->inspect($actor->client_id, $rows);
        $token = (string) Str::uuid();
        $request->session()->forget('portal_order_preview');

        if ($preview['errors'] === []) {
            $request->session()->put('portal_order_preview', [
                'token' => $token, 'user' => $actor->id, 'client' => $actor->client_id,
                'expires' => now()->addMinutes(30)->timestamp, 'rows' => $rows,
            ]);
        }

        return view('client.portal.order-import', compact('preview', 'token'));
    }

    public function confirm(Request $request, OrderWorkbook $workbook): View
    {
        $data = $request->validate(['token' => ['required', 'uuid']]);
        $saved = $request->session()->get('portal_order_preview');
        $actor = $request->user();
        abort_unless($saved && $saved['user'] === $actor->id && $saved['client'] === $actor->client_id
            && $saved['expires'] >= now()->timestamp && hash_equals($saved['token'], $data['token']),
            409, 'La previsualización ya se confirmó o ha caducado. Vuelve a cargar el fichero.');

        $result = $workbook->confirm($actor, $saved['rows']);
        $request->session()->forget('portal_order_preview');
        if ($result['created'] !== []) {
            $request->attributes->set(RecordClientExperienceOperation::RESULT, ExperienceStatistics::IMPORT_CONFIRMED);
        }

        return view('client.portal.order-import', $result);
    }
}
