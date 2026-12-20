<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DispatchDeliveryIncident extends Model
{
    public const UPDATED_AT = null;

    public const CATEGORIES = [
        'absent' => 'Destinatario ausente',
        'refused' => 'Entrega rechazada',
        'damage' => 'Daño observado',
        'delay' => 'Retraso de entrega',
        'other' => 'Otra incidencia',
    ];

    protected $fillable = ['reported_by', 'operation_key', 'category', 'details'];
}
