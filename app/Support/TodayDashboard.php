<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\StockAlertEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final class TodayDashboard
{
    public const TIMEZONE = 'Europe/Madrid';

    public static function ordersFor(User $user): Builder
    {
        return MerchandiseRequest::query()->when(
            $user->hasRole(Role::CLIENTE),
            fn (Builder $query) => $query->whereNotNull('client_id')->where('client_id', $user->client_id)
        );
    }

    public static function bookingsFor(User $user): Builder
    {
        return Booking::query()->when(
            $user->hasRole(Role::CLIENTE),
            fn (Builder $query) => $query->whereNotNull('client_id')->where('client_id', $user->client_id)
        );
    }

    public static function prepared(Builder $orders): Builder
    {
        return $orders->whereIn('status', [MerchandiseRequest::STATUS_PREPARING, MerchandiseRequest::STATUS_PARTIALLY_FULFILLED])
            ->whereHas('goodsDispatches', fn (Builder $dispatches) => $dispatches
                ->whereColumn('goods_dispatches.client_id', 'merchandise_requests.client_id')
                ->where('status', GoodsDispatch::STATUS_PREPARING)
                ->whereDoesntHave('lines', fn (Builder $lines) => $lines->whereNull('confirmed_at'))
                ->whereHas('lines', fn (Builder $lines) => $lines->where(fn (Builder $quantity) => $quantity
                    ->where('loaded_pallets', '>', 0)
                    ->orWhere('loaded_peaks', '>', 0)
                    ->orWhere('loaded_partial_units', '>', 0)
                    ->orWhereHas('allocations', fn (Builder $allocation) => $allocation
                        ->where('loaded_pallets', '>', 0)->orWhere('loaded_partial_units', '>', 0)))));
    }

    public static function shippedOn(Builder $orders, string $date): Builder
    {
        $start = CarbonImmutable::parse($date, self::TIMEZONE)->startOfDay();

        return $orders->where('shipped_at', '>=', $start->utc())
            ->where('shipped_at', '<', $start->addDay()->utc());
    }

    public static function upcoming(Builder $bookings): Builder
    {
        return $bookings->whereIn('status', [Booking::STATUS_APPROVED, Booking::STATUS_PLANNED]);
    }

    public static function receiptIncidents(Builder $receipts): Builder
    {
        return $receipts->where('has_incident', true)->where('status', '!=', GoodsReceipt::STATUS_CANCELLED);
    }

    public function forUser(User $user, CarbonImmutable $today): array
    {
        if (! $user->canAccessRole(Role::CLIENTE) || ($user->hasRole(Role::CLIENTE) && $user->client_id === null)) {
            return [];
        }

        $orders = self::ordersFor($user);
        $day = $today->toDateString();
        $end = $today->addDays(6);
        $bookingDates = ['upcoming' => 1, 'date_from' => $day, 'date_to' => $end->toDateString()];
        $bookingCounts = self::upcoming(self::bookingsFor($user))
            ->where('scheduled_date', '>=', $day)
            ->where('scheduled_date', '<', $end->addDay()->toDateString())
            ->select('type')->selectRaw('COUNT(*) AS total')->groupBy('type')->pluck('total', 'type');
        $mixed = (int) ($bookingCounts[Booking::TYPE_MIXED] ?? 0);
        $bookingPeriod = $today->format('d/m').'–'.$end->format('d/m').' · bookings aprobados o planificados';
        $internal = $user->canAccessRole(Role::ALMACEN);

        return [
            'pending' => [
                'label' => 'Pedidos pendientes',
                'count' => (clone $orders)->where('status', MerchandiseRequest::STATUS_PENDING)->count(),
                'period' => 'Estado pendiente actual',
                'url' => route('merchandise-requests.index', ['status' => MerchandiseRequest::STATUS_PENDING]),
            ],
            'prepared' => [
                'label' => 'Pedidos preparados',
                'count' => self::prepared(clone $orders)->count(),
                'period' => 'Carga confirmada en una salida aún abierta',
                'url' => route('merchandise-requests.index', ['prepared' => 1]),
            ],
            'shipped' => [
                'label' => 'Pedidos expedidos',
                'count' => self::shippedOn(clone $orders, $day)->count(),
                'period' => 'Primera expedición registrada el '.$today->format('d/m/Y'),
                'url' => route('merchandise-requests.index', ['shipped_on' => $day]),
            ],
            'arrivals' => [
                'label' => 'Próximas llegadas',
                'count' => (int) ($bookingCounts[Booking::TYPE_ENTRY] ?? 0) + $mixed,
                'period' => $bookingPeriod,
                'url' => route('bookings.index', [...$bookingDates, 'type' => Booking::TYPE_ENTRY]),
            ],
            'departures' => [
                'label' => 'Próximas salidas',
                'count' => (int) ($bookingCounts[Booking::TYPE_EXIT] ?? 0) + $mixed,
                'period' => $bookingPeriod,
                'url' => route('bookings.index', [...$bookingDates, 'type' => Booking::TYPE_EXIT]),
            ],
            ...($internal ? ['stock-alerts' => [
                'label' => 'Alertas de stock pendientes',
                'count' => StockAlertEvent::query()->pendingAction()->count(),
                'period' => 'Sin resolver y sin silencio vigente',
                'url' => route('traceability.alerts.index', ['status' => 'pending']),
            ]] : []),
            'incidents' => [
                'label' => 'Incidencias en entradas',
                'count' => $internal ? self::receiptIncidents(GoodsReceipt::query())->count() : null,
                'period' => $internal ? 'Entradas vigentes con incidencia registrada' : 'Disponible para perfiles internos',
                'url' => $internal ? route('goods-receipts.index', ['incidents' => 1]) : null,
            ],
        ];
    }
}
