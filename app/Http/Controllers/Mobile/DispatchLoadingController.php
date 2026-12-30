<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileDispatchLoading;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DispatchLoadingController
{
    public function __construct(private readonly MobileAccess $mobile, private readonly MobileDispatchLoading $loading) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $input = $request->validate([
            'clientId' => ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'],
            'warehouseId' => ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'],
        ]);
        [$page, $limit] = $this->pagination($request);

        return response()->json($this->loading->index($actor, (int) $input['clientId'], (int) $input['warehouseId'], $page, $limit));
    }

    public function detail(Request $request, int $manifest): JsonResponse
    {
        $actor = $this->actor($request);
        [$page, $limit] = $this->pagination($request);

        return response()->json($this->loading->detail($actor, $manifest, $page, $limit));
    }

    public function lookup(Request $request, int $manifest): JsonResponse
    {
        $actor = $this->actor($request);
        abort_if(strlen($request->getContent()) > 1024, 413);
        abort_unless($request->isJson(), 422);
        $input = $request->json()->all();
        $code = $input['code'] ?? null;
        abort_unless(array_keys($input) === ['code'] && is_string($code) && mb_strlen($code) <= 120
            && trim($code) !== '' && ! preg_match('/[\x00-\x1f\x7f]/', trim($code)), 422);

        return response()->json($this->loading->lookup($actor, $manifest, $code));
    }

    private function actor(Request $request): User
    {
        abort_unless(config('mobile.variant') === 'grouped' && config('mobile.dispatch_loading_read') === true, 404);
        $actor = $request->user();
        abort_unless($actor->hasRole(Role::ALMACEN) && $this->mobile->hasOperationalScope($actor), 403);

        return $actor;
    }

    private function pagination(Request $request): array
    {
        $input = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:1000'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:50']]);

        return [(int) ($input['page'] ?? 1), (int) ($input['limit'] ?? 20)];
    }
}
