<?php

namespace App\Models;

use App\Support\Locations\LocationCode;
use Illuminate\Database\Eloquent\Model;

class LocationCodeAlias extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['warehouse_id', 'location_id', 'code'];

    public static function remember(Location $location, string $previousCode): void
    {
        self::query()->firstOrCreate([
            'warehouse_id' => $location->warehouse_id,
            'location_id' => $location->id,
            'code' => LocationCode::normalize($previousCode),
        ]);
    }

    public static function owner(int $warehouseId, mixed $code): ?int
    {
        $normalized = LocationCode::normalize($code);
        $id = $normalized === '' ? null : self::query()
            ->where('warehouse_id', $warehouseId)->where('code', $normalized)->value('location_id');

        return $id === null ? null : (int) $id;
    }

    public static function matches(Location $location, mixed $code): bool
    {
        $normalized = LocationCode::normalize($code);

        return $normalized !== '' && ($normalized === LocationCode::normalize($location->code)
            || (! $location->retired() && self::owner($location->warehouse_id, $normalized) === $location->id));
    }
}
