<?php

namespace App\Services\ClientExperience;

use App\Models\ClientExperiencePublication;
use Carbon\CarbonImmutable;
use PDOException;

final class CorporateContent
{
    public const TIMEZONE = 'Europe/Madrid';

    /** @return array{reflection: string, slogan: string} */
    public static function today(): array
    {
        $date = CarbonImmutable::today(self::TIMEZONE);
        $catalog = self::catalog($date);

        try {
            $publication = ClientExperiencePublication::query()->where('publication_date', $date->toDateString())->first(['reflection', 'slogan']);
        } catch (PDOException) {
            return $catalog;
        }

        return [
            'reflection' => $publication?->reflection ?? $catalog['reflection'],
            'slogan' => $publication?->slogan ?? $catalog['slogan'],
        ];
    }

    /** @return array{reflection: string, slogan: string} */
    public static function catalog(CarbonImmutable $date): array
    {
        static $reflections;
        static $slogans;

        $reflections ??= require resource_path('client-experience/reflections.php');
        $slogans ??= require resource_path('client-experience/slogans.php');
        $local = $date->setTimezone(self::TIMEZONE);
        $calendarDay = intdiv(CarbonImmutable::parse($local->toDateString(), 'UTC')->timestamp, 86400);
        $sloganCount = count($slogans);
        $sloganIndex = (($calendarDay % $sloganCount) + $sloganCount) % $sloganCount;

        return ['reflection' => $reflections[$local->month][$local->day - 1], 'slogan' => $slogans[$sloganIndex]];
    }
}
