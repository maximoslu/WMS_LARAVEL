<?php

namespace App\Models;

use App\Models\Concerns\ImmutableLedgerRecord;
use Illuminate\Database\Eloquent\Model;

class OperationalTaskEvent extends Model
{
    use ImmutableLedgerRecord;

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $hidden = ['fingerprint', 'operation_key'];

    protected function casts(): array
    {
        return ['result' => 'array'];
    }
}
