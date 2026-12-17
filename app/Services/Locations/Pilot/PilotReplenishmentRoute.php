<?php

namespace App\Services\Locations\Pilot;

use App\Models\Location;
use App\Services\Locations\Eligibility\LocationAccreditation;
use App\Services\Locations\Eligibility\LocationUse;
use App\Services\Locations\LocationIntegrityService;
use Illuminate\Support\Facades\DB;

final class PilotReplenishmentRoute
{
    public function __construct(
        private readonly LocationIntegrityService $integrity,
        private readonly LocationAccreditation $accreditation,
    ) {}

    public function enabled(int $client, int $warehouse, Location $waiting, Location $destination, bool $current = false): bool
    {
        return $waiting->id !== $destination->id
            && (int) $waiting->warehouse_id === $warehouse && (int) $destination->warehouse_id === $warehouse
            && $this->integrity->isCanonicalActiveLocation($waiting)
            && $this->integrity->isCanonicalActiveLocation($destination)
            && $this->accreditation->operationalUse($waiting, $current) === LocationUse::Available
            && ! DB::table('pilot_protected_locations')->where('location_id', $waiting->id)
                ->when($current, fn ($query) => $query->sharedLock())->first()
            && DB::table('pilot_replenishment_routes as route')
                ->join('pilot_protected_locations as protected', 'protected.location_id', '=', 'route.destination_location_id')
                ->where('route.waiting_location_id', $waiting->id)->where('route.destination_location_id', $destination->id)
                ->where('protected.client_id', $client)->where('protected.warehouse_id', $warehouse)
                ->where('protected.product_units_reconciled', true)
                ->when($current, fn ($query) => $query->sharedLock())->first() !== null;
    }
}
