<?php

namespace App\Services\Stock;

use App\Models\Role;
use App\Models\StockInventorySchedule;
use App\Models\StockInventorySession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryCountScheduler
{
    public function __construct(private readonly BlindStockCount $counts) {}

    public function runDue(): int
    {
        $created = 0;
        StockInventorySchedule::query()->where('active', true)->whereDate('next_date', '<=', today())
            ->eachById(function (StockInventorySchedule $candidate) use (&$created): void {
                $created += (int) $this->runSchedule($candidate->id);
            });

        return $created;
    }

    private function runSchedule(int $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $schedule = StockInventorySchedule::query()->lockForUpdate()->findOrFail($id);
            if (! $schedule->active || $schedule->next_date->isAfter(today())) {
                return false;
            }

            try {
                $actor = User::query()->with('role')->find($schedule->created_by);
                if (! $actor?->active || ! $actor->canAccessRole(Role::ADMINISTRACION)
                    || ($actor->client_id !== null && $actor->client_id !== (int) $schedule->scope['client_id'])) {
                    throw ValidationException::withMessages(['schedule' => 'Pausa esta regla y crea otra con una cuenta administrativa habilitada.']);
                }
                $open = StockInventorySession::query()->where('mode', StockInventorySession::MODE_BLIND)
                    ->where('client_id', $schedule->scope['client_id'])->where('scope_filters->schedule_id', $id)
                    ->where('status', StockInventorySession::STATUS_IN_PROGRESS)->exists();
                if ($open) {
                    $schedule->update(['last_result' => 'Hay un recuento anterior de esta regla abierto.']);

                    return false;
                }

                $session = $this->counts->start($actor, [...$schedule->scope, 'schedule_id' => $id], 'cycle');
                $schedule->update([
                    'next_date' => today()->addDays($schedule->interval_days),
                    'last_result' => $session ? 'Creado recuento #'.$session->id : 'Sin partidas para esta zona y clase.',
                ]);

                return $session !== null;
            } catch (ValidationException $exception) {
                $schedule->update(['last_result' => $exception->validator->errors()->first()]);

                return false;
            }
        }, 5);
    }
}
