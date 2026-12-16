<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\EventStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Event;
use App\Models\User;
use Carbon\CarbonImmutable;

class AdminReportService
{
    /**
     * @return array<string, mixed>
     */
    public function generateSummary(?CarbonImmutable $from = null, ?CarbonImmutable $to = null): array
    {
        /** @var array<string, int> $userCounts */
        $userCounts = User::query()
            ->selectRaw('role, COUNT(*) as aggregate')
            ->groupBy('role')
            ->pluck('aggregate', 'role')
            ->map(static fn (mixed $count): int => is_numeric($count) ? (int) $count : 0)
            ->all();

        /** @var array<string, int> $eventCounts */
        $eventCounts = Event::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(static fn (mixed $count): int => is_numeric($count) ? (int) $count : 0)
            ->all();

        $bookingQuery = Booking::query()
            ->when($from !== null, static fn ($q) => $q->where('created_at', '>=', $from))
            ->when($to !== null, static fn ($q) => $q->where('created_at', '<=', $to));

        /** @var array<string, int> $bookingCounts */
        $bookingCounts = (clone $bookingQuery)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(static fn (mixed $count): int => is_numeric($count) ? (int) $count : 0)
            ->all();

        $confirmedTotals = Booking::query()
            ->where('status', BookingStatus::Confirmed)
            ->when($from !== null, static fn ($q) => $q->where('confirmed_at', '>=', $from))
            ->when($to !== null, static fn ($q) => $q->where('confirmed_at', '<=', $to))
            ->selectRaw('COALESCE(SUM(seats), 0) as total_seats, COALESCE(SUM(total_amount), 0) as total_revenue')
            ->first();

        $confirmedSeats = $confirmedTotals !== null && is_numeric($confirmedTotals->getAttribute('total_seats'))
            ? (int) $confirmedTotals->getAttribute('total_seats')
            : 0;

        $confirmedRevenue = $confirmedTotals !== null && is_numeric($confirmedTotals->getAttribute('total_revenue'))
            ? number_format((float) $confirmedTotals->getAttribute('total_revenue'), 2, '.', '')
            : '0.00';

        $revenueByEvent = Booking::query()
            ->selectRaw('event_id, COALESCE(SUM(seats), 0) as confirmed_seats, COALESCE(SUM(total_amount), 0) as confirmed_revenue')
            ->where('status', BookingStatus::Confirmed)
            ->when($from !== null, static fn ($q) => $q->where('confirmed_at', '>=', $from))
            ->when($to !== null, static fn ($q) => $q->where('confirmed_at', '<=', $to))
            ->groupBy('event_id')
            ->get()
            ->keyBy('event_id');

        $eventBreakdown = Event::query()
            ->with('organiser:id,name,email')
            ->orderByDesc('date')
            ->limit(25)
            ->get()
            ->map(static function (Event $event) use ($revenueByEvent): array {
                $stats = $revenueByEvent->get($event->id);
                $eventConfirmedSeats = $stats !== null && is_numeric($stats->getAttribute('confirmed_seats'))
                    ? (int) $stats->getAttribute('confirmed_seats')
                    : 0;
                $eventRevenue = $stats !== null && is_numeric($stats->getAttribute('confirmed_revenue'))
                    ? number_format((float) $stats->getAttribute('confirmed_revenue'), 2, '.', '')
                    : '0.00';

                return [
                    'id' => $event->id,
                    'title' => $event->title,
                    'venue' => $event->venue,
                    'date' => $event->date->toISOString(),
                    'status' => $event->status->value,
                    'organiser' => $event->organiser !== null ? [
                        'id' => $event->organiser->id,
                        'name' => $event->organiser->name,
                        'email' => $event->organiser->email,
                    ] : null,
                    'total_seats' => $event->total_seats,
                    'available_seats' => $event->available_seats,
                    'confirmed_seats' => $eventConfirmedSeats,
                    'confirmed_revenue' => $eventRevenue,
                ];
            })
            ->all();

        return [
            'filters' => [
                'from' => $from?->toISOString(),
                'to' => $to?->toISOString(),
            ],
            'users' => [
                'total' => array_sum($userCounts),
                'admins' => $userCounts[UserRole::Admin->value] ?? 0,
                'organisers' => $userCounts[UserRole::Organiser->value] ?? 0,
                'attendees' => $userCounts[UserRole::Attendee->value] ?? 0,
            ],
            'events' => [
                'total' => array_sum($eventCounts),
                'draft' => $eventCounts[EventStatus::Draft->value] ?? 0,
                'published' => $eventCounts[EventStatus::Published->value] ?? 0,
                'cancelled' => $eventCounts[EventStatus::Cancelled->value] ?? 0,
            ],
            'bookings' => [
                'total' => array_sum($bookingCounts),
                'held' => $bookingCounts[BookingStatus::Held->value] ?? 0,
                'confirmed' => $bookingCounts[BookingStatus::Confirmed->value] ?? 0,
                'cancelled' => $bookingCounts[BookingStatus::Cancelled->value] ?? 0,
                'expired' => $bookingCounts[BookingStatus::Expired->value] ?? 0,
                'confirmed_seats' => $confirmedSeats,
                'confirmed_revenue' => $confirmedRevenue,
            ],
            'event_breakdown' => $eventBreakdown,
        ];
    }
}
