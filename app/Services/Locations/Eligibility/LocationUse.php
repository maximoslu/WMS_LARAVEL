<?php

declare(strict_types=1);

namespace App\Services\Locations\Eligibility;

enum LocationUse
{
    case Available;
    case Blocked;
    case Quarantine;
}
