<?php

namespace App\Http\Controllers\Mobile;

use App\Services\Mobile\MobileSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class SessionController
{
    private const IDENTIFIER = 'regex:/\A[A-Za-z0-9_-]{1,128}\z/';

    public function environment(): JsonResponse
    {
        return response()->json([
            'environment' => 'laboratory',
            'apiRevision' => config('mobile.revision'),
            'minimumClientRevision' => config('mobile.minimum_revision'),
        ]);
    }

    public function store(Request $request, MobileSessionService $sessions): JsonResponse
    {
        $data = $this->json($request, [
            'login' => ['required', 'string', 'email:rfc', 'max:254'],
            'password' => ['required', 'string', 'max:1024'],
            'installation' => ['required', 'array:id,platform'],
            'installation.id' => ['required', 'string', self::IDENTIFIER],
            'installation.platform' => ['required', Rule::in(['android', 'ios', 'web'])],
        ]);
        $result = $sessions->signIn($request, $data['login'], $data['password'], $data['installation']);

        return response()->json($result, isset($result['methods']) ? 202 : 201);
    }

    public function mfa(Request $request, MobileSessionService $sessions): JsonResponse
    {
        $data = $this->json($request, [
            'challengeId' => ['required', 'string', self::IDENTIFIER],
            'installationId' => ['required', 'string', self::IDENTIFIER],
            'method' => ['required', Rule::in(['totp', 'recovery'])],
            'code' => ['required', 'string', 'max:128'],
        ]);

        return response()->json($sessions->answerFactor(
            $request, $data['challengeId'], $data['installationId'], $data['method'], $data['code'],
        ), 201);
    }

    public function refresh(Request $request, MobileSessionService $sessions): JsonResponse
    {
        $data = $this->json($request, [
            'refreshToken' => ['required', 'string', 'max:2048'],
            'installationId' => ['required', 'string', self::IDENTIFIER],
        ]);

        return response()->json($sessions->refresh($request, $data['refreshToken'], $data['installationId']));
    }

    public function destroy(Request $request, MobileSessionService $sessions): Response
    {
        $sessions->revoke($request);

        return response()->noContent();
    }

    public function index(Request $request, MobileSessionService $sessions): JsonResponse
    {
        $input = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:1000']]);

        return response()->json($sessions->activeForAccount($request, (int) ($input['page'] ?? 1)));
    }

    public function destroyOther(Request $request, MobileSessionService $sessions, string $mobileSession): Response
    {
        $sessions->revokeOther($request, $mobileSession);

        return response()->noContent();
    }

    private function json(Request $request, array $rules): array
    {
        $keys = array_filter(array_keys($rules), fn (string $key): bool => ! str_contains($key, '.'));
        $prefixed = ['body' => ['required', 'array:'.implode(',', $keys)]];
        foreach ($rules as $path => $rule) {
            $prefixed['body.'.$path] = $rule;
        }

        return Validator::make(['body' => $request->json()->all()], $prefixed)->validate()['body'];
    }
}
