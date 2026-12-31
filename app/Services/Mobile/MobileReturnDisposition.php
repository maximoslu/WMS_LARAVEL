<?php

namespace App\Services\Mobile;

enum MobileReturnDisposition: string
{
    case Accept = 'accept';
    case Reject = 'reject';
    case Hold = 'hold';

    public function capability(): string
    {
        return match ($this) {
            self::Accept => 'returns.reintegrate',
            self::Reject => 'returns.reject',
            self::Hold => 'returns.hold',
        };
    }

    public function enabled(): bool
    {
        $flag = match ($this) {
            self::Accept => 'mobile.return_reintegration',
            self::Reject => 'mobile.return_rejection',
            self::Hold => 'mobile.return_hold',
        };

        return config('mobile.variant') === 'grouped' && config($flag) === true;
    }

    public function requiresLocation(): bool
    {
        return $this !== self::Reject;
    }
}
