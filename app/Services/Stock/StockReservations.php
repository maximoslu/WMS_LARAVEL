<?php

namespace App\Services\Stock;

use App\Models\LogisticUnit;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\StockReservationEvent;
use App\Models\User;
use App\Support\Stock\LotNormalizer;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class StockReservations
{
    public function __construct(private readonly StockAvailability $availability) {}

    /** @param list<string> $serials */
    public function revise(
        MerchandiseRequest $order,
        int $lineId,
        int $batchId,
        int $quantity,
        string $operationKey,
        User $actor,
        ?int $reservationId = null,
        ?int $logisticUnitId = null,
        array $serials = [],
        ?CarbonInterface $expiresAt = null,
        ?string $reason = null,
    ): StockReservation {
        if ($quantity < 0 || ($quantity === 0 && $reservationId === null)) {
            $this->invalid('Indica una cantidad válida para la reserva.');
        }

        $serials = StockSerials::parse(implode("\n", $serials), 'reservation');
        $serialKeys = $this->serialKeys($serials);
        sort($serialKeys);
        $fingerprint = hash('sha256', json_encode([
            $lineId, $batchId, $quantity, $reservationId, $logisticUnitId, $serialKeys,
            $expiresAt?->toJSON(), $reason,
        ], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($order, $lineId, $batchId, $quantity, $operationKey, $actor, $reservationId, $logisticUnitId, $serials, $expiresAt, $reason, $fingerprint): StockReservation {
            $order = MerchandiseRequest::query()->lockForUpdate()->findOrFail($order->id);
            $previous = StockReservationEvent::query()->where('merchandise_request_id', $order->id)
                ->where('operation_key', $operationKey)->first();
            if ($previous !== null) {
                if ($previous->fingerprint !== $fingerprint) {
                    $this->invalid('La clave de operación ya se utilizó con otros datos.');
                }

                return $previous->reservation;
            }

            $line = $order->lines()->findOrFail($lineId);
            $batch = StockPallet::query()->where('client_id', $order->client_id)->lockForUpdate()->findOrFail($batchId);
            $active = StockReservation::query()->where('stock_pallet_id', $batch->id)->active()
                ->orderBy('id')->lockForUpdate()->get();
            $reservation = $reservationId === null
                ? new StockReservation([
                    'client_id' => $order->client_id,
                    'merchandise_request_id' => $order->id,
                    'merchandise_request_line_id' => $line->id,
                    'stock_pallet_id' => $batch->id,
                    'logistic_unit_id' => $logisticUnitId,
                    'remaining_units' => 0,
                ])
                : $active->first(fn (StockReservation $entry) => $entry->id === $reservationId
                    && (int) $entry->merchandise_request_line_id === $lineId);
            if ($reservation === null || ($reservation->exists && $reservation->logistic_unit_id !== $logisticUnitId)) {
                $this->invalid('La reserva no está activa en la partida indicada.');
            }

            $before = $reservation->remaining_units;
            $this->validateOrder($order, $line, $batch, $reservation, $quantity);
            if ($quantity < $before && ! filled($reason)) {
                $this->invalid('Indica el motivo de la liberación.');
            }

            if ($quantity > 0) {
                if ($expiresAt?->isPast()) {
                    $this->invalid('La fecha de caducidad de la reserva debe ser futura.');
                }
                $this->validatePhysicalSelection($batch, $active->reject(fn (StockReservation $entry) => $entry->is($reservation)), $logisticUnitId, $serials, $quantity);
            }

            $reservation->fill([
                'remaining_units' => $quantity,
                'serials' => $quantity > 0 ? $serials : [],
                'expires_at' => $expiresAt,
            ])->save();

            $event = match (true) {
                $reservation->wasRecentlyCreated => 'created',
                $quantity < $before => 'released',
                default => 'modified',
            };
            $this->record($reservation, $event, $before, $operationKey, $fingerprint, $actor, $reason);

            return $reservation;
        }, attempts: 5);
    }

    private function validateOrder(
        MerchandiseRequest $order,
        MerchandiseRequestLine $line,
        StockPallet $batch,
        StockReservation $reservation,
        int $quantity,
    ): void {
        if (! in_array($order->status, [
            MerchandiseRequest::STATUS_PENDING, MerchandiseRequest::STATUS_PREPARING,
            MerchandiseRequest::STATUS_PARTIALLY_FULFILLED,
        ], true)) {
            $this->invalid('El pedido no admite cambios de reserva en su estado actual.');
        }
        if ($quantity <= $reservation->remaining_units) {
            return;
        }
        if ($order->client->stock_reservations_enabled_at === null) {
            $this->invalid('Las reservas todavía no están activadas para este cliente.');
        }
        if ((int) $line->item_id !== (int) $batch->item_id
            || (filled($line->lot) && LotNormalizer::normalize($line->lot) !== $batch->lot)) {
            $this->invalid('El artículo y el lote deben corresponder a la línea del pedido.');
        }

        $alreadyReserved = (int) StockReservation::query()->active()->where('merchandise_request_line_id', $line->id)
            ->when($reservation->exists, fn ($query) => $query->whereKeyNot($reservation->id))->sum('remaining_units');
        if ($quantity + $alreadyReserved > ($line->requiredUnits() ?? $line->requestedUnitsTotal())) {
            $this->invalid('La reserva supera la cantidad solicitada en la línea.');
        }
    }

    /** @param Collection<int, StockReservation> $other */
    private function validatePhysicalSelection(StockPallet $batch, Collection $other, ?int $logisticUnitId, array $serials, int $quantity): void
    {
        if ($quantity + $other->sum('remaining_units') > $this->availability->eligibleUnits($batch)) {
            $this->invalid('La partida no tiene suficientes unidades elegibles y libres.');
        }

        $units = $batch->logisticUnits()->inStock()->orderBy('id')->lockForUpdate()->get();
        $serialKeys = $this->serialKeys($serials);
        if ($logisticUnitId !== null) {
            $unit = $units->find($logisticUnitId);
            if ($unit === null || $unit->quantity() !== $quantity
                || $other->contains(fn (StockReservation $entry): bool => $entry->logistic_unit_id === $logisticUnitId)
                || array_diff($this->unitSerialKeys($unit), $serialKeys) !== []) {
                $this->invalid('La matrícula debe estar libre y reservarse con todo su contenido.');
            }
        } elseif ($quantity + $other->whereNull('logistic_unit_id')->sum('remaining_units')
            > $this->availability->eligibleUnits($batch) - $units->sum(fn (LogisticUnit $unit): int => $unit->quantity())
            || $units->contains(fn (LogisticUnit $unit): bool => array_intersect($serialKeys, $this->unitSerialKeys($unit)) !== [])) {
            $this->invalid('Identifica la matrícula para reservar su contenido.');
        }

        if ($serials === [] && ! $batch->serial_tracked) {
            return;
        }

        if (! $batch->serial_tracked || count($serials) !== $quantity
            || array_diff($serialKeys, $this->serialKeys($batch->serialNumbers())) !== []
            || $other->contains(fn (StockReservation $entry): bool => array_intersect($serialKeys, $this->serialKeys($entry->serials ?? [])) !== [])) {
            $this->invalid('Selecciona un número de serie libre de la partida por unidad reservada.');
        }
    }

    private function record(StockReservation $reservation, string $event, int $before, string $operationKey, string $fingerprint, ?User $actor, ?string $reason): void
    {
        $reservation->events()->create([
            'merchandise_request_id' => $reservation->merchandise_request_id,
            'user_id' => $actor?->id,
            'operation_key' => $operationKey,
            'fingerprint' => $fingerprint,
            'event' => $event,
            'before_units' => $before,
            'after_units' => $reservation->remaining_units,
            'reason' => $reason,
            'details' => [
                'client_id' => $reservation->client_id,
                'line_id' => $reservation->merchandise_request_line_id,
                'batch_id' => $reservation->stock_pallet_id,
                'logistic_unit_id' => $reservation->logistic_unit_id,
                'serials_before' => $reservation->getPrevious()['serials'] ?? $reservation->getOriginal('serials'),
                'serials_after' => $reservation->serials,
                'expires_at' => $reservation->expires_at?->toJSON(),
            ],
        ]);
    }

    /** @return list<string> */
    private function unitSerialKeys(LogisticUnit $unit): array
    {
        return $this->serialKeys(array_merge(...array_map(
            fn (array $piece): array => $piece['serials'] ?? [],
            $unit->contents['pieces'],
        )));
    }

    /** @return list<string> */
    private function serialKeys(array $numbers): array
    {
        return array_map(mb_strtoupper(...), $numbers);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['reservation' => $message]);
    }
}
