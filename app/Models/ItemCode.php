<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ItemCode extends Model
{
    public const KINDS = [
        'reference' => 'Referencia alternativa',
        'ean' => 'EAN',
        'barcode' => 'Otro código de barras',
    ];

    public $timestamps = false;

    protected $fillable = ['client_id', 'value', 'kind', 'variant', 'packaging'];

    protected $hidden = ['value_key'];

    protected static function booted(): void
    {
        static::saving(fn (self $code) => $code->value_key = self::key($code->value));
    }

    public static function key(string $value): string
    {
        return mb_strtoupper($value);
    }

    public static function validEan(string $value): bool
    {
        if (! preg_match('/^(?:[0-9]{8}|[0-9]{13})$/D', $value)) {
            return false;
        }

        $sum = 0;
        foreach (str_split(strrev($value)) as $position => $digit) {
            $sum += (int) $digit * ($position % 2 === 0 ? 1 : 3);
        }

        return $sum % 10 === 0;
    }
}
