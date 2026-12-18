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
}
