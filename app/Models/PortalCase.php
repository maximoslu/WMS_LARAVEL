<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class PortalCase extends Model
{
    public const STATES = ['open' => 'Abierta', 'in_progress' => 'En atención', 'resolved' => 'Resuelta'];

    public const CATEGORIES = ['incident' => 'Incidencia', 'service' => 'Solicitud de servicio', 'question' => 'Consulta'];

    protected $fillable = ['public_id', 'client_id', 'opened_by', 'assigned_to', 'subject', 'category', 'status', 'return_public_id'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(PortalCaseMessage::class);
    }
}
