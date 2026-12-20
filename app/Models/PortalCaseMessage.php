<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PortalCaseMessage extends Model
{
    protected $fillable = ['author_id', 'from_staff', 'body', 'attachment_path', 'attachment_name'];

    protected $hidden = ['attachment_path'];

    protected function casts(): array
    {
        return ['from_staff' => 'boolean'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
