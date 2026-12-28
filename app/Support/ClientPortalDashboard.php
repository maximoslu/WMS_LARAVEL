<?php

namespace App\Support;

use App\Http\Middleware\EnsureClientPortalSelfService;
use App\Models\Booking;
use App\Models\GoodsDispatch;
use App\Models\MerchandiseRequest;
use App\Models\ReturnCase;
use App\Models\Role;
use App\Models\User;
use App\Support\Stock\StockOverviewBuilder;
use Carbon\CarbonImmutable;

final class ClientPortalDashboard
{
    public function __construct(
        private readonly StockOverviewBuilder $stock,
        private readonly MerchandiseRequestProgress $progress,
    ) {}

    public function forUser(User $user, CarbonImmutable $today): array
    {
        $client = $user->client;
        if (! $user->hasRole(Role::CLIENTE) || $user->portal_permissions !== null
            || ! $user->active || $client === null || ! $client->active) {
            return [];
        }

        $selfService = EnsureClientPortalSelfService::allowsClient($client);
        $end = $today->addDays(6);
        $orders = TodayDashboard::ordersFor($user)->whereIn('status', [
            MerchandiseRequest::STATUS_PENDING,
            MerchandiseRequest::STATUS_PREPARING,
            MerchandiseRequest::STATUS_PARTIALLY_FULFILLED,
        ]);
        $latestOrders = (clone $orders)->latest('id')->limit(5)->get();
        $partialOrders = $latestOrders->where('status', MerchandiseRequest::STATUS_PARTIALLY_FULFILLED);
        $arrivals = TodayDashboard::upcoming(TodayDashboard::bookingsFor($user))
            ->whereIn('type', [Booking::TYPE_ENTRY, Booking::TYPE_MIXED])
            ->whereBetween('scheduled_date', [$today->toDateString(), $end->toDateString()]);
        $incidents = ClientPortalActivity::incidents($client->id);
        $movements = ClientPortalActivity::movements($client->id)
            ->latest('effective_at')->latest('id')->limit(6)
            ->get(['id', 'movement_type', 'sku', 'lot', 'units_delta', 'effective_at']);

        $recentDispatches = GoodsDispatch::query()
            ->where('client_id', $client->id)
            ->withWhereHas('merchandiseRequest', fn ($query) => $query
                ->where('client_id', $client->id)
                ->where('status', '!=', MerchandiseRequest::STATUS_DRAFT))
            ->whereIn('status', [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED])
            ->whereNotNull('sent_at')
            ->latest('sent_at')->latest('id')->limit(3)
            ->get(['id', 'merchandise_request_id', 'dispatch_number', 'status', 'sent_at'])
            ->filter(fn (GoodsDispatch $dispatch) => $dispatch->merchandiseRequest !== null);

        return [
            'client' => $client,
            'storedPallets' => $client->show_stock_total_to_client ? $this->stock->clientPhysicalPalletTotal($user) : null,
            'orderCount' => (clone $orders)->count(),
            'orders' => $latestOrders,
            'orderProgress' => $this->progress->forOrders($partialOrders),
            'recentDispatches' => $recentDispatches,
            'arrivalCount' => (clone $arrivals)->count(),
            'arrivals' => $arrivals->orderBy('scheduled_date')->orderBy('scheduled_time_from')->orderBy('id')->limit(4)->get(),
            'arrivalPeriod' => $today->format('d/m').'–'.$end->format('d/m'),
            'arrivalUrl' => route('bookings.index', [
                'upcoming' => 1,
                'type' => Booking::TYPE_ENTRY,
                'date_from' => $today->toDateString(),
                'date_to' => $end->toDateString(),
            ]),
            'selfService' => $selfService,
            'pendingReturns' => $selfService && ! EnsureClientPortalSelfService::pilotMode()
                ? ReturnCase::query()->where('client_id', $client->id)
                    ->whereIn('state', ['requested', 'authorized', 'inspection'])->count()
                : null,
            'extensions' => ClientPortalExtensions::forUser($user),
            'incidentCount' => (clone $incidents)->count(),
            'incidents' => $incidents->latest('received_at')->latest('id')->limit(3)
                ->get(['id', 'receipt_number', 'incident_notes', 'received_at']),
            'movements' => $movements,
        ];
    }
}
