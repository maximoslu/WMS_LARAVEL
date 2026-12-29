<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class ClientExperiencePublication extends Model
{
    protected $fillable = ['publication_date', 'reflection', 'slogan', 'version'];

    protected $casts = ['version' => 'integer'];
}
