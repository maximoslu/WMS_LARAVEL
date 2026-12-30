<?php

namespace App\Services\WarehouseVisual;

final class DesignerCodes
{
    public const STANDARD = 'MAXIMO';

    public const COMPACT = 'compact';

    public static function normalizePrefix(string $prefix): ?string
    {
        $prefix = trim($prefix, " \t\n\r\v\f");

        return $prefix === '' ? null : strtoupper($prefix);
    }

    public static function prefix(string $code): ?string
    {
        return preg_match('/\A(?:NAVE[ -]*|N)?0*([1-9][0-9]{0,5})(?:\z|[- ])/i', trim($code), $matches)
            ? 'N'.$matches[1] : null;
    }

    public static function family(string $type): string
    {
        return match ($type) {
            'rack' => 'E',
            'aisle', 'floor-aisle', 'rack-aisle', 'traffic' => 'C',
            'wall' => 'P',
            'floor', 'slot' => 'U',
            default => '',
        };
    }

    public static function assign(array $objects, bool $includeLegacy = true): array
    {
        $used = [];
        foreach ($objects as $object) {
            $number = self::number($object);
            if ($number !== null) {
                $used[self::sequence($object)][$number] = true;
            }
            if ($object['type'] === 'floor-aisle' || $object['type'] === 'floor') {
                $compact = array_replace($object, ['code_style' => self::COMPACT]);
                $suggested = self::number($compact);
                if ($suggested !== null) {
                    $used[self::sequence($compact)][$suggested] = true;
                }
            }
        }
        $next = [];
        foreach ($objects as &$object) {
            $family = self::sequence($object);
            if ($family === '' || (! $includeLegacy && ! self::compact($object)) || self::number($object) !== null) {
                continue;
            }
            $number = $next[$family] ?? 1;
            while (isset($used[$family][$number])) {
                $number++;
            }
            $object['number'] = $number;
            $used[$family][$number] = true;
            $next[$family] = $number + 1;
        }
        unset($object);

        return $objects;
    }

    public static function element(array $object, ?string $prefix): ?string
    {
        if (! empty($object['code'])) {
            return $object['code'];
        }
        $family = self::family($object['type']);

        if (self::compact($object)) {
            return self::compactElement($object, $prefix);
        }

        return $prefix !== null && $family !== '' && isset($object['number']) ? $prefix.$family.$object['number'] : null;
    }

    public static function compact(array $object): bool
    {
        return ($object['code_style'] ?? null) === self::COMPACT;
    }

    public static function compactElement(array $object, ?string $prefix): ?string
    {
        $number = self::number(array_replace($object, ['code_style' => self::COMPACT]));
        if ($prefix === null || $number === null || self::family($object['type']) === '') {
            return null;
        }

        return match ($object['type']) {
            'floor-aisle' => $prefix.'-CALLE-'.$number,
            'floor' => $prefix.'-ZONA-'.$number,
            'rack' => sprintf('%s-E%02d', $prefix, $number),
            'slot' => sprintf('%s-U%02d', $prefix, $number),
            default => $prefix.self::family($object['type']).$number,
        };
    }

    public static function number(array $object): ?int
    {
        if (self::compact($object) && $object['type'] === 'floor-aisle') {
            $street = self::namedStreetNumber($object);
            if ($street !== null) {
                return $street;
            }

            $aisle = trim((string) ($object['aisle'] ?? ''));
            if (preg_match('/\A0*[1-9][0-9]{0,5}\z/D', $aisle)) {
                return (int) $aisle;
            }
        }

        return ! empty($object['number']) ? (int) $object['number'] : null;
    }

    public static function namedStreetNumber(array $object): ?int
    {
        return preg_match('/\ACalle[ \t]+(0*[1-9][0-9]{0,5})\z/iD', trim($object['label'] ?? ''), $matches)
            ? (int) $matches[1] : null;
    }

    private static function sequence(array $object): string
    {
        return self::compact($object) ? match ($object['type']) {
            'floor-aisle' => 'CALLE',
            'floor' => 'ZONA',
            default => self::family($object['type']),
        } : self::family($object['type']);
    }
}
