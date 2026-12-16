<?php

namespace App\Http\Controllers;

use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\ReceiptQuarantineCase;
use App\Services\GoodsReceipts\ReceiptQuarantine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ReceiptQuarantineController extends Controller
{
    public function __construct(private readonly ReceiptQuarantine $quarantine) {}

    public function store(Request $request, GoodsReceipt $goodsReceipt, GoodsReceiptLine $line): RedirectResponse
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:1000'],
            'evidence' => ['required', 'file', 'mimes:jpeg,png,pdf', 'max:10240'],
            'operation_key' => ['required', 'uuid'],
        ]);
        $this->quarantine->record($request->user(), $goodsReceipt, $line, (int) $data['quantity'], $data['reason'], $request->file('evidence'), $data['operation_key']);

        return to_route('goods-receipts.show', $goodsReceipt)->with('status', 'Daño registrado. La partida quedará bloqueada al confirmar la entrada.');
    }

    public function release(Request $request, GoodsReceipt $goodsReceipt, ReceiptQuarantineCase $quarantine): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000'], 'operation_key' => ['required', 'uuid']]);
        $this->quarantine->release($request->user(), $goodsReceipt, $quarantine, $data['reason'], $data['operation_key']);

        return to_route('goods-receipts.show', $goodsReceipt)->with('status', 'Cuarentena liberada y auditada.');
    }

    public function evidence(Request $request, GoodsReceipt $goodsReceipt, ReceiptQuarantineCase $quarantine): StreamedResponse
    {
        $this->quarantine->authorizeCase($request->user(), $goodsReceipt, $quarantine);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($quarantine->evidence_path), 404);

        return $disk->download($quarantine->evidence_path, basename($quarantine->evidence_path), [
            'Content-Type' => $quarantine->evidence_mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
