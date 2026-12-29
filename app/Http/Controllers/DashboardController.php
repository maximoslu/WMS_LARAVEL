<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Role;
use App\Services\ClientExperience\PortalExperience;
use App\Services\GoogleCalendarService;
use App\Support\Bookings\GoogleCalendarEventDeduplicator;
use App\Support\ClientPortalDashboard;
use App\Support\Notifications\NotificationPresentation;
use App\Support\TodayDashboard;
use App\Support\WmsNavigation;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        GoogleCalendarService $googleCalendarService,
        GoogleCalendarEventDeduplicator $eventDeduplicator,
        TodayDashboard $todayDashboard,
        ClientPortalDashboard $clientPortal,
    ): View {
        $user = $request->user();
        $pendingByModule = $user->unreadNotifications()
            ->get()
            ->map(fn ($notification): ?string => NotificationPresentation::dashboardModuleKey($notification))
            ->filter()
            ->countBy();
        $navigationSections = collect(WmsNavigation::sectionsForUser($user))
            ->map(function (array $section) use ($pendingByModule): array {
                $section['children'] = collect($section['children'])
                    ->map(function (array $child) use ($pendingByModule): array {
                        $child['pending_count'] = (int) $pendingByModule->get($child['key'], 0);

                        return $child;
                    })
                    ->all();

                return $section;
            })
            ->all();
        $today = CarbonImmutable::now(TodayDashboard::TIMEZONE)->startOfDay();
        $calendarStart = now(TodayDashboard::TIMEZONE)->startOfWeek(Carbon::MONDAY);
        $calendarEnd = $calendarStart->copy()->addDays(6);
        $calendarBookings = TodayDashboard::bookingsFor($user)
            ->with(['client'])
            ->whereIn('status', [
                Booking::STATUS_APPROVED,
                Booking::STATUS_PLANNED,
                Booking::STATUS_IN_PROGRESS,
            ])
            ->whereBetween('scheduled_date', [$calendarStart->toDateString(), $calendarEnd->toDateString()])
            ->orderBy('scheduled_date')
            ->orderBy('scheduled_time_from')
            ->get();
        $showGoogleCalendarLayer = $user->canAccessRole(Role::ALMACEN);
        $googleCalendarEvents = $showGoogleCalendarLayer
            ? $googleCalendarService->getEventsBetween($calendarStart, $calendarEnd)
            : collect();
        $googleCalendarEvents = $eventDeduplicator->removeEquivalentEvents($googleCalendarEvents, $calendarBookings);
        $calendarDays = collect(range(0, 6))
            ->map(function (int $offset) use ($calendarStart, $calendarBookings, $googleCalendarEvents): array {
                $date = $calendarStart->copy()->addDays($offset);

                return [
                    'date' => $date,
                    'bookings' => $calendarBookings
                        ->filter(fn (Booking $booking) => $booking->scheduled_date?->isSameDay($date))
                        ->values(),
                    'google_events' => $googleCalendarEvents
                        ->filter(fn (array $event) => $event['starts_at']->isSameDay($date))
                        ->values(),
                ];
            });

        $isClient = $user->hasRole(Role::CLIENTE);
        $data = [
            'navigationSections' => $navigationSections,
            'isClient' => $isClient,
            'todayIndicators' => $todayDashboard->forUser($user, $today),
            'bookingCalendarDays' => $calendarDays,
            'bookingCalendarStart' => $calendarStart,
            'bookingCalendarEnd' => $calendarEnd,
            'showGoogleCalendarLayer' => $showGoogleCalendarLayer,
        ];

        if (! $isClient) {
            return view('dashboard.index', $data);
        }

        return view('client.portal.index', $data + [
            'portal' => $clientPortal->forUser($user, $today),
            'experience' => app(PortalExperience::class)->forUser($user),
        ]);
    }
}
