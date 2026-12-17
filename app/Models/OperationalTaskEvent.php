<?php

namespace App\Models;

use App\Models\Concerns\ImmutableLedgerRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OperationalTaskEvent extends Model
{
    use ImmutableLedgerRecord;

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $hidden = ['fingerprint', 'operation_key'];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    protected function casts(): array
    {
        return ['result' => 'array'];
    }
}
