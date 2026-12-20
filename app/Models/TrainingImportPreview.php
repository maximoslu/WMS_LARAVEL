<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrainingImportPreview extends Model
{
    protected $fillable = ['workspace_id', 'user_id', 'public_id', 'workspace_revision', 'rows', 'errors', 'applied_at'];

    protected function casts(): array
    {
        return ['workspace_revision' => 'integer', 'rows' => 'array', 'errors' => 'array', 'applied_at' => 'datetime'];
    }
}
