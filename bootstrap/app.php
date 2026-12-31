<?php

use App\Http\Middleware\EnsureMinimumRole;
use App\Http\Middleware\EnsureTwoFactorSession;
use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\RestrictPortalDelegates;
use App\Http\Middleware\TrackUserActivity;
use App\Services\Locations\Pilot\PilotWriteConflict;
use App\Support\Mobile\MobileApiResponse;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands()
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->replace(HandleCors::class, MobileAwareCors::class);
        $middleware->web(append: [
            EnsureTwoFactorSession::class,
            RestrictPortalDelegates::class,
            TrackUserActivity::class,
        ]);

        $middleware->alias([
            'minimum.role' => EnsureMinimumRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(fn (Throwable $error, Request $request) => MobileApiResponse::exception($error, $request));
        $exceptions->dontFlash(['buyer_access_code', 'code', 'recovery_code']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/v1/*') || $request->routeIs('global-search.index') || $request->expectsJson()
        );

        $exceptions->render(function (QueryException $exception, Request $request) {
            if (PilotWriteConflict::matches($exception)) {
                return $request->expectsJson()
                    ? response()->json(['message' => PilotWriteConflict::MESSAGE], 409)
                    : response(PilotWriteConflict::MESSAGE, 409);
            }
        });

        $exceptions->render(function (PostTooLargeException $exception, Request $request) {
            if ($request->is('stock/importar/previsualizar')) {
                $maximumMegabytes = (int) ceil((int) config('wms.stock_imports.max_file_kilobytes', 2048) / 1024);

                return back()
                    ->withErrors([
                        'file' => 'El fichero de stock no puede superar '.$maximumMegabytes.' MB.',
                    ]);
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'El documento no puede superar los 50 MB.',
                ], 413);
            }

            return back()
                ->withInput($request->except('document'))
                ->withErrors([
                    'document' => 'El documento no puede superar los 50 MB.',
                ]);
        });
    })->create();
