<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OperationalTaskScope extends Model
{
    protected $fillable = ['user_id', 'client_id', 'warehouse_id', 'enabled'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }
}
