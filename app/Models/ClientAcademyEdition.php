<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClientAcademyEdition extends Model
{
    protected $primaryKey = 'module';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['module', 'content', 'published', 'challenge_published', 'publish_at', 'updated_by'];

    protected function casts(): array
    {
        return ['content' => 'array', 'published' => 'boolean', 'challenge_published' => 'boolean', 'publish_at' => 'datetime'];
    }
}
