<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class WarehousePlanRevision extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['warehouse_id', 'scenario', 'version', 'created_by', 'geometry'];

    protected function casts(): array
    {
        return ['geometry' => 'array', 'version' => 'integer'];
    }

    public static function currentPublished(int $warehouse): ?self
    {
        return self::query()->where('warehouse_id', $warehouse)->where('scenario', '')->latest('version')->first();
    }

    public function controlsCatalog(): bool
    {
        return array_key_exists('catalog_changes', $this->geometry);
    }

    public function catalogLocationIds(): array
    {
        return $this->controlsCatalog()
            ? array_map('intval', array_filter(array_column($this->geometry['features'], 'location_id')))
            : [];
    }
}
