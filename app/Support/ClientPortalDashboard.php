<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\MerchandiseRequest;
use App\Models\ReturnCase;
use App\Models\User;
use App\Support\Stock\StockOverviewBuilder;
use Carbon\CarbonImmutable;

final class ClientPortalDashboard
{
    public function __construct(private readonly StockOverviewBuilder $stock) {}

    public function forUser(User $user, CarbonImmutable $today): array
    {
        $client = $user->client;
        if (! $user->active || $client === null || ! $client->active) {
            return [];
        }

        $end = $today->addDays(6);
        $orders = TodayDashboard::ordersFor($user)->whereIn('status', [
            MerchandiseRequest::STATUS_PENDING,
            MerchandiseRequest::STATUS_PREPARING,
            MerchandiseRequest::STATUS_PARTIALLY_FULFILLED,
        ]);
        $arrivals = TodayDashboard::upcoming(TodayDashboard::bookingsFor($user))
            ->whereIn('type', [Booking::TYPE_ENTRY, Booking::TYPE_MIXED])
            ->whereBetween('scheduled_date', [$today->toDateString(), $end->toDateString()]);
        $incidents = ClientPortalActivity::incidents($client->id);
        $movements = ClientPortalActivity::movements($client->id)
            ->latest('effective_at')->latest('id')->limit(6)
            ->get(['id', 'movement_type', 'sku', 'lot', 'units_delta', 'effective_at']);

        return [
            'client' => $client,
            'storedPallets' => $client->show_stock_total_to_client ? $this->stock->clientPhysicalPalletTotal($user) : null,
            'orderCount' => (clone $orders)->count(),
            'orders' => $orders->latest('id')->limit(5)->get(),
            'arrivalCount' => (clone $arrivals)->count(),
            'arrivals' => $arrivals->orderBy('scheduled_date')->orderBy('scheduled_time_from')->orderBy('id')->limit(4)->get(),
            'arrivalPeriod' => $today->format('d/m').'–'.$end->format('d/m'),
            'arrivalUrl' => route('bookings.index', [
                'upcoming' => 1,
                'type' => Booking::TYPE_ENTRY,
                'date_from' => $today->toDateString(),
                'date_to' => $end->toDateString(),
            ]),
            'pendingReturns' => ReturnCase::query()->where('client_id', $client->id)
                ->whereIn('state', ['requested', 'authorized', 'inspection'])->count(),
            'extensions' => ClientPortalExtensions::forUser($user),
            'incidentCount' => (clone $incidents)->count(),
            'incidents' => $incidents->latest('received_at')->latest('id')->limit(3)
                ->get(['id', 'receipt_number', 'incident_notes', 'received_at']),
            'movements' => $movements,
        ];
    }
}
