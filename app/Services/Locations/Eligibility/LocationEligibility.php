<?php

declare(strict_types=1);

namespace App\Services\Locations\Eligibility;

use App\Models\Client;
use App\Models\Location;
use App\Models\Warehouse;
use Closure;
use LogicException;

final class LocationEligibility
{
    /**
     * The caller resolves the actor's authorized client and warehouse before calling this service.
     * The profile reader supplies certified facts for each location, including total occupation.
     *
     * @param  list<int>  $locationIds  Candidate IDs in the requested warehouse.
     * @param  list<string>  $acceptedTypes
     * @param  Closure(Location, bool): ?LocationProfile  $readProfile  The boolean requests current reads under lock.
     * @return array<int, array{status: string, reason: string, message: string, metric: ?string}>
     */
    public function proposals(
        int $clientId,
        int $warehouseId,
        array $locationIds,
        array $acceptedTypes,
        ?string $family,
        LocationMeasures $load,
        Closure $readProfile,
    ): array {
        $outsideScope = $this->outsideScope();
        $warehouse = $this->warehouse($clientId, $warehouseId, false);

        if ($warehouse === null || $locationIds === []) {
            return array_fill_keys($locationIds, $outsideScope);
        }

        $locations = $warehouse->locations()->whereKey($locationIds)->orderBy('code')->orderBy('id')->get();
        $decisions = [];

        foreach ($locations as $location) {
            $decisions[$location->id] = $this->evaluate($warehouse, $location, $clientId, $acceptedTypes, $family, $load, $readProfile, false);
        }

        return $decisions + array_fill_keys($locationIds, $outsideScope);
    }

    /**
     * The caller owns the transaction and keeps it open through any authorized movement.
     * Changes to the authoritative profile and to destination occupation must use the same lock.
     *
     * @param  list<string>  $acceptedTypes
     * @param  Closure(Location, bool): ?LocationProfile  $readProfile
     * @return array{status: string, reason: string, message: string, metric: ?string}
     */
    public function revalidate(
        int $clientId,
        int $warehouseId,
        int $locationId,
        array $acceptedTypes,
        ?string $family,
        LocationMeasures $load,
        Closure $readProfile,
    ): array {
        if ((new Location)->getConnection()->transactionLevel() === 0) {
            throw new LogicException('La revalidación requiere una transacción del llamador.');
        }

        $warehouse = $this->warehouse($clientId, $warehouseId, true);
        $location = $warehouse === null ? null : (new LocationCapacityLock)->acquire([$locationId], $warehouse->id)->first();

        return $location === null
            ? $this->outsideScope()
            : $this->evaluate($warehouse, $location, $clientId, $acceptedTypes, $family, $load, $readProfile, true);
    }

    private function warehouse(int $clientId, int $warehouseId, bool $currentRead): ?Warehouse
    {
        $client = Client::query()->whereKey($clientId)->where('active', true);
        if (($currentRead ? $client->sharedLock() : $client)->first(['id']) === null) {
            return null;
        }

        $query = Warehouse::query()->whereKey($warehouseId)->where(function ($query) use ($clientId): void {
            $query->where('client_id', $clientId)->orWhereNull('client_id');
        });

        return ($currentRead ? $query->sharedLock() : $query)->first();
    }

    /** @return array{status: string, reason: string, message: string, metric: ?string} */
    private function evaluate(
        Warehouse $warehouse,
        Location $location,
        int $clientId,
        array $acceptedTypes,
        ?string $family,
        LocationMeasures $load,
        Closure $readProfile,
        bool $currentRead,
    ): array {
        $profile = $readProfile($location, $currentRead);
        if ($profile?->clientIds !== null && ! in_array($clientId, $profile->clientIds, true)) {
            return $this->outsideScope();
        }

        if ($warehouse->client_id === null && $profile?->clientIds === null) {
            return $this->outsideScope();
        }

        if (! $warehouse->active || ! $location->active) {
            return $this->decision('rejected', 'inactive', 'La nave o la ubicación está inactiva.');
        }

        if ($profile?->use === LocationUse::Blocked || $profile?->use === LocationUse::Quarantine) {
            return $profile->use === LocationUse::Blocked
                ? $this->decision('rejected', 'blocked', 'La ubicación está bloqueada.')
                : $this->decision('rejected', 'quarantine', 'La ubicación está reservada a cuarentena.');
        }

        if ($profile === null || $profile->limits->amounts === []) {
            return $this->decision('review', 'capacity_missing', 'Falta acreditar la capacidad de la ubicación.');
        }

        if ($profile->use === null || trim($profile->type ?? '') === '' || $acceptedTypes === []) {
            return $this->decision('review', 'use_missing', 'Falta acreditar el estado o los tipos de ubicación admitidos.');
        }

        if (! in_array($profile->type, $acceptedTypes, true)) {
            return $this->decision('rejected', 'type_mismatch', 'El tipo de ubicación es incompatible con la operación.');
        }

        if (! $profile->anyFamily || $profile->familyCodes !== null) {
            if ($profile->familyCodes === null || trim($family ?? '') === '') {
                return $this->decision('review', 'family_missing', 'Falta la familia o su regla de compatibilidad.');
            }

            if (! in_array($family, $profile->familyCodes, true)) {
                return $this->decision('rejected', 'family_mismatch', 'La familia no está autorizada en la ubicación.');
            }
        }

        return $this->checkCapacity($profile, $load);
    }

    /** @return array{status: string, reason: string, message: string, metric: ?string} */
    private function checkCapacity(LocationProfile $profile, LocationMeasures $load): array
    {
        // The profile reader declares each applicable capacity axis, even when its limit is unknown.
        if (in_array(null, $profile->limits->amounts, true)) {
            return $this->decision('review', 'capacity_missing', 'Falta acreditar un límite aplicable de la ubicación.');
        }

        $hasPositiveLoad = false;
        foreach ($profile->limits->amounts as $unit => $limit) {
            $occupied = $profile->occupied->amounts[$unit] ?? null;
            $incoming = $load->amounts[$unit] ?? null;
            if ($incoming === null || $occupied === null) {
                return $this->decision('review', 'measure_missing', 'Falta la ocupación o la medida de la carga en la unidad exigida.', $unit);
            }

            if ($incoming > $limit - $occupied) {
                return $this->decision('rejected', 'insufficient_capacity', 'La capacidad residual es insuficiente.', $unit);
            }

            $hasPositiveLoad = $hasPositiveLoad || $incoming > 0;
        }

        if (! $hasPositiveLoad) {
            return $this->decision('review', 'measure_missing', 'Falta una medida positiva de carga en alguna unidad de capacidad.');
        }

        $limits = $profile->limits->dimensions();
        if ($profile->requiresDimensions || array_filter($limits) !== []) {
            if ($profile->orientation !== null && $load->orientation === null) {
                return $this->decision('review', 'orientation_missing', 'Falta acreditar la orientación de carga.');
            }

            if ($profile->orientation !== null && $profile->orientation !== $load->orientation) {
                return $this->decision('rejected', 'orientation_mismatch', 'La orientación de la carga es incompatible con el hueco.');
            }

            foreach ($load->dimensions() as $axis => $size) {
                if ($limits[$axis] === null || $size === null) {
                    return $this->decision('review', 'dimension_missing', 'Faltan dimensiones completas de hueco y carga en la orientación acreditada.', $axis);
                }

                if ($size > $limits[$axis]) {
                    return $this->decision('rejected', 'dimension_exceeded', 'La dimensión de la carga supera el límite del hueco.', $axis);
                }
            }
        }

        return $this->decision('eligible', 'within_limits', 'La ubicación admite la carga según el ámbito, uso, familia y límites acreditados.');
    }

    /** @return array{status: string, reason: string, message: string, metric: ?string} */
    private function outsideScope(): array
    {
        return $this->decision('rejected', 'out_of_scope', 'La ubicación no está disponible en el ámbito solicitado.');
    }

    /** @return array{status: string, reason: string, message: string, metric: ?string} */
    private function decision(string $status, string $reason, string $message, ?string $metric = null): array
    {
        return ['status' => $status, 'reason' => $reason, 'message' => $message, 'metric' => $metric];
    }
}
