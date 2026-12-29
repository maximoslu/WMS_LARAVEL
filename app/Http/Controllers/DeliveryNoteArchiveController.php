<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Services\GoodsReceipts\GoodsReceiptDocumentArchive;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class DeliveryNoteArchiveController extends Controller
{
    private const SESSION_KEY = 'receipt_document_archive';

    public function preview(Request $request, GoodsReceiptDocumentArchive $archive): RedirectResponse
    {
        $data = $request->validate([
            'client_id' => ['required', 'integer', 'exists:clients,id'],
            'receipt_ids' => ['required', 'array', 'min:1', 'max:'.GoodsReceiptDocumentArchive::MAX_DOCUMENTS],
            'receipt_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ], [
            'receipt_ids.required' => 'Selecciona al menos un albarán de entrada.',
            'receipt_ids.max' => 'Selecciona hasta '.GoodsReceiptDocumentArchive::MAX_DOCUMENTS.' albaranes de entrada.',
            'receipt_ids.*.distinct' => 'Cada albarán debe seleccionarse una sola vez.',
        ]);

        $client = Client::query()->findOrFail($data['client_id']);
        $documents = $archive->preview($client, $request->user(), array_map('intval', array_values($data['receipt_ids'])));

        $request->session()->put(self::SESSION_KEY, [
            'user' => $request->user()->id,
            'client' => $client->id,
            'token' => (string) Str::uuid(),
            'expires' => now()->addMinutes(15)->timestamp,
            'documents' => $documents,
        ]);

        return redirect()->route('delivery-notes.archive.review');
    }

    public function review(Request $request, GoodsReceiptDocumentArchive $archive): Response|RedirectResponse
    {
        $selection = $this->current($request);
        if ($selection === null) {
            return redirect()->route('delivery-notes.management.index')
                ->withErrors(['receipts' => 'La selección ya no está disponible. Vuelve a elegir los albaranes.']);
        }

        $client = Client::query()->findOrFail($selection['client']);
        try {
            $archive->visibleReceipts($client, $request->user(), array_keys($selection['documents']));
        } catch (ValidationException $exception) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('delivery-notes.management.index')->withErrors($exception->errors());
        }

        return response()->view('delivery-notes.management.archive', [
            'client' => $client,
            'selection' => $selection,
            'bytes' => array_sum(array_column($selection['documents'], 'bytes')),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function download(Request $request, GoodsReceiptDocumentArchive $archive): BinaryFileResponse|RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'uuid']]);
        $selection = $this->current($request);
        abort_unless($selection !== null && hash_equals($selection['token'], $data['token']),
            409, 'La selección ya no está disponible. Vuelve a elegir los albaranes.');

        try {
            $client = Client::query()->findOrFail($selection['client']);
            $path = $archive->download($client, $request->user(), $selection['documents']);
        } catch (ValidationException $exception) {
            return redirect()->route('delivery-notes.archive.review')->withErrors($exception->errors());
        }

        clearstatcache(true, $path);

        return response()->download($path, 'albaranes-entrada-'.now()->format('Ymd').'.zip', [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend(true);
    }

    private function current(Request $request): ?array
    {
        $selection = $request->session()->get(self::SESSION_KEY);

        return $selection && $selection['user'] === $request->user()->id && $selection['expires'] >= now()->timestamp
            && GoodsReceiptDocumentArchive::allows($request->user(), $selection['client'])
            ? $selection
            : null;
    }
}
