<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\MerchandiseRequest;
use App\Models\User;
use App\Support\MerchandiseRequestCsv;
use App\Support\OperationalTable;
use App\Support\TodayDashboard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class MerchandiseRequestSelectionController extends Controller
{
    private const SESSION_KEY = 'merchandise_request_csv_selection';

    public function preview(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'client_id' => ['required', 'integer', 'min:1'],
            'order_ids' => ['required', 'array', 'list', 'min:1', 'max:'.MerchandiseRequestCsv::MAX_SELECTED],
            'order_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ], [
            'order_ids.required' => 'Selecciona al menos un pedido.',
            'order_ids.max' => 'Selecciona hasta '.MerchandiseRequestCsv::MAX_SELECTED.' pedidos.',
            'order_ids.*.distinct' => 'Cada pedido debe aparecer una sola vez.',
        ]);
        $actor = $request->user();
        $client = $this->client($actor, (int) $data['client_id']);
        $rows = $this->rows($actor, $client, array_map('intval', $data['order_ids']));

        $request->session()->put(self::SESSION_KEY, [
            'actor' => $actor->id,
            'client' => $client->id,
            'token' => (string) Str::uuid(),
            'expires' => now()->addMinutes(15)->timestamp,
            'rows' => $rows,
        ]);

        return redirect()->route('merchandise-requests.selection.review');
    }

    public function review(Request $request): Response|RedirectResponse
    {
        $selection = $this->current($request);
        if ($selection === null) {
            return $this->lost();
        }

        $actor = $request->user();
        $client = $this->client($actor, $selection['client']);
        try {
            $rows = $this->rows($actor, $client, array_keys($selection['rows']));
        } catch (ValidationException $exception) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('merchandise-requests.index', ['client_id' => $client->id])->withErrors($exception->errors());
        }

        $updated = $rows !== $selection['rows'];
        if ($updated) {
            $selection['rows'] = $rows;
            $selection['token'] = (string) Str::uuid();
            $request->session()->put(self::SESSION_KEY, $selection);
        }

        return response()->view('merchandise-requests.selection', [
            'client' => $client,
            'headers' => MerchandiseRequestCsv::OFFICE_HEADERS,
            'selection' => $selection,
            'updated' => $updated,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function download(Request $request): StreamedResponse|RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'uuid']]);
        $selection = $this->current($request);
        abort_unless($selection !== null && hash_equals($selection['token'], $data['token']),
            409, 'La revisión ha caducado o ha cambiado. Vuelve a revisar la selección.');

        $actor = $request->user();
        $client = $this->client($actor, $selection['client']);
        try {
            $rows = $this->rows($actor, $client, array_keys($selection['rows']));
        } catch (ValidationException $exception) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('merchandise-requests.index', ['client_id' => $client->id])->withErrors($exception->errors());
        }
        if ($rows !== $selection['rows']) {
            return redirect()->route('merchandise-requests.selection.review')
                ->withErrors(['order_ids' => 'El CSV ha cambiado. Revisa de nuevo todos los pedidos antes de descargarlo.']);
        }

        return OperationalTable::streamCsv(
            'pedidos-seleccionados.csv',
            MerchandiseRequestCsv::OFFICE_HEADERS,
            $rows,
            fn (array $row): array => $row,
        );
    }

    private function current(Request $request): ?array
    {
        $selection = $request->session()->get(self::SESSION_KEY);

        return $selection && $selection['actor'] === $request->user()->id && $selection['expires'] >= now()->timestamp
            ? $selection
            : null;
    }

    private function client(User $actor, int $clientId): Client
    {
        abort_unless(MerchandiseRequestCsv::maySelect($actor, $clientId), 404);

        return Client::query()->where('active', true)->findOrFail($clientId);
    }

    private function rows(User $actor, Client $client, array $ids): array
    {
        $rows = TodayDashboard::ordersFor($actor)->where('client_id', $client->id)->whereKey($ids)
            ->with('client:id,name')->orderByDesc('id')->get()
            ->mapWithKeys(fn (MerchandiseRequest $order): array => [$order->id => MerchandiseRequestCsv::officeRow($order)]);

        if ($rows->count() !== count($ids)) {
            throw ValidationException::withMessages(['order_ids' => 'La selección contiene pedidos que ya no están disponibles para este cliente. Vuelve a seleccionarlos.']);
        }

        return $rows->all();
    }

    private function lost(): RedirectResponse
    {
        return redirect()->route('merchandise-requests.index')
            ->withErrors(['order_ids' => 'La selección ha caducado. Vuelve a elegir los pedidos.']);
    }
}
