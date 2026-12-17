<?php

namespace App\Http\Controllers;

use App\Models\ClientDeliveryRecipient;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ClientPortalRecipientController extends Controller
{
    public function index(Request $request): View
    {
        return view('client.portal.recipients', [
            'recipients' => $this->recipients($request)->orderBy('name')->orderBy('id')->paginate(15),
            'recipient' => null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->recipients($request)->create($this->validateRecipient($request));

        return to_route('client-portal.recipients.index')->with('status', 'Destinatario guardado.');
    }

    public function edit(Request $request, int $recipient): View
    {
        return view('client.portal.recipients', [
            'recipients' => null,
            'recipient' => $this->recipient($request, $recipient),
        ]);
    }

    public function update(Request $request, int $recipient): RedirectResponse
    {
        $this->recipient($request, $recipient)->update($this->validateRecipient($request));

        return to_route('client-portal.recipients.index')->with('status', 'Destinatario actualizado.');
    }

    public function destroy(Request $request, int $recipient): RedirectResponse
    {
        $this->recipient($request, $recipient)->delete();

        return to_route('client-portal.recipients.index')->with('status', 'Destinatario eliminado de la agenda.');
    }

    private function recipients(Request $request): HasMany
    {
        return $request->user()->client->deliveryRecipients();
    }

    private function recipient(Request $request, int $id): ClientDeliveryRecipient
    {
        return $this->recipients($request)->findOrFail($id);
    }

    private function validateRecipient(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'address' => ['required', 'string', 'max:1800'],
        ]);
    }
}
