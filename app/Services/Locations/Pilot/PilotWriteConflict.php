<?php

namespace App\Services\Locations\Pilot;

use Illuminate\Database\QueryException;
use Throwable;

final class PilotWriteConflict
{
    public const MESSAGE = 'La ubicación pertenece al perímetro protegido del piloto.';

    public static function matches(Throwable $exception): bool
    {
        return $exception instanceof QueryException
            && str_contains((string) $exception->getPrevious()?->getMessage(), 'WMS_PILOT_LOCATION_PROTECTED');
    }
}
