<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class DispatchTransportService extends Model
{
    protected $fillable = [
        'client_id', 'warehouse_id', 'mode', 'carrier_name', 'carrier_tax_id',
        'service', 'zone', 'timezone', 'cutoff_time', 'working_days', 'holidays',
    ];

    protected function casts(): array
    {
        return ['working_days' => 'array', 'holidays' => 'array'];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function cutoffFor(string $date): CarbonImmutable
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, $this->timezone);
        if (! in_array($day->isoWeekday(), $this->working_days, true) || in_array($date, $this->holidays, true)) {
            throw ValidationException::withMessages(['departure_date' => 'El servicio no opera ese día.']);
        }

        $time = substr($this->cutoff_time, 0, 5);
        $cutoff = $day->setTimeFromTimeString($time);
        if ($cutoff->format('H:i') !== $time) {
            throw ValidationException::withMessages(['departure_date' => 'La hora de corte no existe ese día en la zona horaria del servicio.']);
        }

        return $cutoff->utc();
    }
}
