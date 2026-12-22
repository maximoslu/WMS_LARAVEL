<?php

namespace App\Services\WarehouseVisual;

final class DesignerCodes
{
    public const STANDARD = 'MAXIMO';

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

    public static function assign(array $objects): array
    {
        $used = [];
        foreach ($objects as $object) {
            $family = self::family($object['type']);
            if ($family !== '' && ! empty($object['number'])) {
                $used[$family][(int) $object['number']] = true;
            }
        }
        $next = [];
        foreach ($objects as &$object) {
            $family = self::family($object['type']);
            if ($family === '' || ! empty($object['number'])) {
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

        return $prefix && $family && isset($object['number']) ? $prefix.$family.$object['number'] : null;
    }
}
