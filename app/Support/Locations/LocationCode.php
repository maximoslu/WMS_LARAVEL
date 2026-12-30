<?php

namespace App\Support\Locations;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class LocationCode
{
    public static function normalize(mixed $value): string
    {
        $code = mb_strtoupper(trim((string) $value));
        $code = preg_replace('/\s+/u', ' ', $code) ?? $code;
        if (preg_match('/^(?:NAVE\s*38\s*[- ]\s*)?(?:CALLE|UBICACION)\s+([0-9]+|[A-F])$/u', $code, $matches) === 1) {
            $code = $matches[1];
        }

        if ($code !== '' && ctype_digit($code)) {
            return (string) ((int) $code);
        }

        return $code;
    }

    /** @return list<string> */
    public static function expectedEdelvivesCodes(): array
    {
        return [
            ...array_map(static fn (int $code): string => (string) $code, range(0, 45)),
            ...range('A', 'F'),
        ];
    }

    /** @return array{0: int, 1: int, 2: string} */
    public static function naturalSortKey(mixed $value): array
    {
        $code = self::normalize($value);

        if ($code !== '' && ctype_digit($code)) {
            return [0, (int) $code, ''];
        }

        $letterIndex = array_search($code, range('A', 'F'), true);

        if ($letterIndex !== false) {
            return [1, $letterIndex, ''];
        }

        return [2, 0, $code];
    }

    public static function compareNaturally(mixed $left, mixed $right): int
    {
        return strnatcasecmp(self::normalize($left), self::normalize($right));
    }

    public static function applyNaturalOrder(Builder $query, string $column = 'code'): Builder
    {
        $wrapped = DB::getQueryGrammar()->wrap($column);
        $sqlite = DB::connection()->getDriverName() === 'sqlite';
        $digits = fn (string $sql): string => $sqlite
            ? "({$sql} GLOB '[0-9]*' AND {$sql} NOT GLOB '*[^0-9]*')"
            : "({$sql} REGEXP '^[0-9]+$')";
        $concat = fn (string ...$parts): string => $sqlite ? '('.implode(' || ', $parts).')' : 'CONCAT('.implode(', ', $parts).')';
        $pad = fn (string $sql): string => 'SUBSTR('.$concat("'000000'", $sql).', -6)';
        $integer = $sqlite ? 'INTEGER' : 'UNSIGNED';

        // Keep the historical numeric catalogues first and sort compact codes by their numeric element.
        $dash = "INSTR({$wrapped}, '-')";
        $warehouse = "SUBSTR({$wrapped}, 1, {$dash})";
        $warehouseNumber = "SUBSTR({$wrapped}, 2, {$dash} - 2)";
        $suffix = "SUBSTR({$wrapped}, {$dash} + 1)";
        $street = "SUBSTR({$suffix}, 7)";
        $zone = "SUBSTR({$suffix}, 6)";
        $rackDash = "INSTR({$suffix}, '-')";
        $rack = "SUBSTR({$suffix}, 2, {$rackDash} - 2)";
        $rackPosition = "SUBSTR({$suffix}, {$rackDash})";
        $compact = "CASE
            WHEN {$suffix} LIKE 'CALLE-%' AND {$digits($street)} THEN {$concat($warehouse, "'CALLE-'", $pad($street))}
            WHEN {$suffix} LIKE 'ZONA-%' AND {$digits($zone)} THEN {$concat($warehouse, "'ZONA-'", $pad($zone))}
            WHEN {$suffix} LIKE 'E%' AND {$digits($rack)} THEN {$concat($warehouse, "'E'", $pad($rack), $rackPosition)}
            ELSE {$wrapped} END";

        return $query
            ->orderByRaw("CASE WHEN {$digits($wrapped)} THEN 0 ELSE 1 END")
            ->orderByRaw("CASE WHEN {$digits($wrapped)} THEN CAST({$wrapped} AS {$integer}) ELSE NULL END")
            ->orderByRaw("CASE WHEN {$wrapped} LIKE 'N%' AND {$digits($warehouseNumber)} THEN {$compact} ELSE {$wrapped} END")
            ->orderBy($column);
    }
}
