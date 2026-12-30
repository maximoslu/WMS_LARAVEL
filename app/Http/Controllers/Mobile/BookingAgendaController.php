<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Booking;
use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\OperationalTasks\TaskAccess;
use App\Support\TodayDashboard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class BookingAgendaController
{
    public function __construct(private readonly MobileAccess $mobile, private readonly TaskAccess $tasks) {}

    public function index(Request $request): JsonResponse
    {
        $visible = $this->visible($request->user());
        $input = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
            'status' => ['sometimes', Rule::in(Booking::statuses())],
            'type' => ['sometimes', Rule::in(Booking::types())],
            'query' => ['sometimes', 'required', 'string', 'max:120'],
        ]);
        $page = (int) ($input['page'] ?? 1);
        $rows = $visible
            ->when(isset($input['from']), fn (Builder $query) => $query->whereDate('scheduled_date', '>=', $input['from']))
            ->when(isset($input['to']), fn (Builder $query) => $query->whereDate('scheduled_date', '<=', $input['to']))
            ->when(isset($input['status']), fn (Builder $query) => $query->where('status', $input['status']))
            ->when(isset($input['type']), fn (Builder $query) => $query->where('type', $input['type']))
            ->when(isset($input['query']), fn (Builder $query) => $query->whereLike('booking_code', '%'.addcslashes($input['query'], '\\%_').'%'))
            ->orderBy('scheduled_date')->orderBy('scheduled_time_from')->orderBy('id')
            ->simplePaginate(25, page: $page);

        return response()->json([
            'items' => $rows->getCollection()->map($this->row(...))->values(),
            'page' => $page,
            'nextPage' => $rows->hasMorePages() && $page < 1000 ? $page + 1 : null,
        ]);
    }

    public function show(Request $request, string $bookingId): JsonResponse
    {
        $visible = $this->visible($request->user());
        $id = filter_var($bookingId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        return response()->json($this->row($visible->findOrFail($id)));
    }

    private function visible(User $actor): Builder
    {
        abort_unless($this->mobile->canReadBookings($actor), 403);
        $query = TodayDashboard::bookingsFor($actor)->with(['client:id,name', 'warehouse:id,name']);
        if (! $this->mobile->portalOwner($actor) && ! $this->mobile->globalExecutive($actor)) {
            $this->tasks->withinScopes($query, $actor, 'bookings');
        }

        return $query;
    }

    private function row(Booking $booking): array
    {
        return [
            'id' => (string) $booking->id,
            'reference' => $booking->referenceCode(),
            'clientName' => $booking->client?->name,
            'warehouseName' => $booking->warehouse?->name,
            'typeLabel' => Booking::typeOptions()[$booking->type] ?? 'Otro',
            'statusLabel' => Booking::statusOptions()[$booking->status] ?? 'Pendiente de revisar',
            'scheduledDate' => $booking->scheduled_date->toDateString(),
            'timeFrom' => $booking->scheduled_time_from === null ? null : substr($booking->scheduled_time_from, 0, 5),
            'timeTo' => $booking->scheduled_time_to === null ? null : substr($booking->scheduled_time_to, 0, 5),
            'palletsExpected' => $booking->pallets_expected,
            'loadingDock' => $booking->loading_dock,
        ];
    }
}
