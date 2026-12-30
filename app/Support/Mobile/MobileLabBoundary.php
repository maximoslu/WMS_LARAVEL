<?php

namespace App\Support\Mobile;

use Illuminate\Http\Request;

final class MobileLabBoundary
{
    public static function allowsDatabase(): bool
    {
        $database = config('database.connections.mysql');

        return app()->environment('local')
            && config('mobile.enabled') === true
            && config('mobile.lab_id') === 'wms-mobile-lab'
            && config('database.default') === 'mysql'
            && ($database['driver'] ?? null) === 'mysql'
            && ($database['host'] ?? null) === '127.0.0.1'
            && (string) ($database['port'] ?? '') === '33191'
            && ($database['database'] ?? null) === 'wms_mobile_lab'
            && ($database['username'] ?? null) === 'wms_mobile_lab'
            && blank($database['unix_socket'] ?? null)
            && blank($database['url'] ?? null)
            && ! isset($database['read'])
            && ! isset($database['write']);
    }

    public static function allowsRequest(Request $request): bool
    {
        return self::allowsDatabase()
            && in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            && $request->isSecure();
    }
}
