<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class ClientDeliveryRecipient extends Model
{
    protected $fillable = ['name', 'address'];

    public function deliveryAddress(): string
    {
        return $this->name."\n".$this->address;
    }
}
