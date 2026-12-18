<?php

namespace App\Http\Controllers;

use App\Services\Integrations\BuyerOperationAccess;
use App\Services\Integrations\BuyerOperationContext;
use App\Services\Integrations\BuyerOperations;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class BuyerPortalController extends Controller
{
    private const SESSION_KEY = 'buyer_portal.authorization';

    public function access(Request $request): Response
    {
        if ($request->session()->has(self::SESSION_KEY)) {
            return to_route('buyer-portal.operation');
        }

        return response()->view('buyer-portal.access');
    }

    public function authenticate(Request $request, BuyerOperationAccess $access): RedirectResponse
    {
        $data = $request->validate(['buyer_access_code' => ['required', 'string', 'max:512']]);
        try {
            $access->withAuthorized($data['buyer_access_code'], BuyerOperationAccess::READ, fn () => null);
        } catch (HttpExceptionInterface $exception) {
            if (! in_array($exception->getStatusCode(), [401, 403, 404], true)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['buyer_access_code' => 'El código no está disponible.']);
        }

        $request->session()->regenerate(true);
        $request->session()->put(self::SESSION_KEY, Crypt::encryptString($data['buyer_access_code']));

        return to_route('buyer-portal.operation');
    }

    public function operation(Request $request, BuyerOperationAccess $access, BuyerOperations $operations): Response
    {
        try {
            $token = $this->token($request);
            [$order, $canViewReturns] = $access->withAuthorized($token, BuyerOperationAccess::READ,
                fn (BuyerOperationContext $context): array => [$operations->summary($context), $context->canRequestReturn],
            );
            $returns = $canViewReturns
                ? $access->withAuthorized($token, BuyerOperationAccess::RETURNS, $operations->returnRequests(...))
                : null;
        } catch (DecryptException) {
            return $this->logout($request);
        } catch (HttpExceptionInterface $exception) {
            if (! in_array($exception->getStatusCode(), [401, 403, 404], true)) {
                throw $exception;
            }

            return $this->logout($request)->withErrors(['buyer_access_code' => 'Introduce un código disponible para esta compra.']);
        }

        return response()->view('buyer-portal.operation', [
            'order' => $order, 'returns' => $returns, 'operationKey' => (string) Str::uuid(),
        ]);
    }

    public function requestReturn(Request $request, BuyerOperationAccess $access, BuyerOperations $operations): RedirectResponse
    {
        $data = $request->validate(['operation_key' => ['required', 'uuid']]);
        $access->withAuthorized($this->token($request), BuyerOperationAccess::RETURNS,
            fn (BuyerOperationContext $context): array => $operations->requestReturn(
                $context, $data['operation_key'], $request->only(['shipment_reference', 'reason', 'comment']),
            ),
        );

        return to_route('buyer-portal.operation')->with('status', 'Solicitud recibida.');
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION_KEY);
        $request->session()->regenerate(true);

        return to_route('buyer-portal.access');
    }

    private function token(Request $request): string
    {
        $encrypted = $request->session()->get(self::SESSION_KEY);

        return $encrypted ? Crypt::decryptString($encrypted) : '';
    }
}
