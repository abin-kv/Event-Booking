<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\Booking\HoldBookingDTO;
use App\DTOs\Booking\PaymentWebhookDTO;
use App\Enums\BookingStatus;
use App\Enums\EventStatus;
use App\Mail\BookingConfirmedMail;
use App\Models\Booking;
use App\Models\Event;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingService
{
    public function __construct(
        private readonly WaitlistService $waitlistService,
    ) {}

    /**
     * @return array{booking: Booking, replayed: bool}
     */
    public function holdSeats(User $user, HoldBookingDTO $dto): array
    {
        $existing = Booking::with('event')
            ->where('user_id', $user->id)
            ->where('idempotency_key', $dto->idempotencyKey)
            ->first();

        if ($existing instanceof Booking) {
            return [
                'booking' => $existing,
                'replayed' => true,
            ];
        }

        try {
            $booking = DB::transaction(function () use ($user, $dto): Booking {
                $event = Event::whereKey($dto->eventId)
                    ->lockForUpdate()
                    ->first();

                if (! $event instanceof Event) {
                    throw ValidationException::withMessages([
                        'event_id' => ['Event not found.'],
                    ]);
                }

                if ($event->status !== EventStatus::Published) {
                    throw ValidationException::withMessages([
                        'event_id' => ['Tickets can only be booked for published events.'],
                    ]);
                }

                if ($event->date->isPast()) {
                    throw ValidationException::withMessages([
                        'event_id' => ['Cannot book tickets for an event that has already started.'],
                    ]);
                }

                if ($event->available_seats < $dto->seats) {
                    throw ValidationException::withMessages([
                        'seats' => ["Only {$event->available_seats} seat(s) remaining for this event."],
                    ]);
                }

                $event->available_seats -= $dto->seats;
                $event->save();

                $totalAmount = bcmul((string) $event->price, (string) $dto->seats, 2);

                return Booking::create([
                    'reference' => 'BK-'.Str::upper(Str::random(10)),
                    'user_id' => $user->id,
                    'event_id' => $event->id,
                    'seats' => $dto->seats,
                    'total_amount' => $totalAmount,
                    'status' => BookingStatus::Held,
                    'idempotency_key' => $dto->idempotencyKey,
                    'hold_expires_at' => CarbonImmutable::now()->addMinutes(10),
                ]);
            }, 3);

            $booking->load('event');

            return [
                'booking' => $booking,
                'replayed' => false,
            ];
        } catch (UniqueConstraintViolationException) {
            /** @var Booking $concurrentBooking */
            $concurrentBooking = Booking::with('event')
                ->where('user_id', $user->id)
                ->where('idempotency_key', $dto->idempotencyKey)
                ->firstOrFail();

            return [
                'booking' => $concurrentBooking,
                'replayed' => true,
            ];
        }
    }

    /**
     * @throws AuthorizationException
     */
    public function verifyWebhookSignature(string $rawPayload, ?string $signatureHeader): void
    {
        $secret = (string) config('services.payment.webhook_secret', '');

        if ($secret === '' || $signatureHeader === null || $signatureHeader === '') {
            throw new AuthorizationException('Invalid webhook signature.');
        }

        $expected = hash_hmac('sha256', $rawPayload, $secret);
        $provided = str_starts_with($signatureHeader, 'sha256=')
            ? substr($signatureHeader, 7)
            : $signatureHeader;

        if (! hash_equals($expected, $provided)) {
            throw new AuthorizationException('Invalid webhook signature.');
        }
    }

    public function handlePaymentWebhook(PaymentWebhookDTO $dto): Booking
    {
        if (strtolower($dto->status) !== 'succeeded') {
            throw ValidationException::withMessages([
                'status' => ['Unsupported or non-succeeded payment status.'],
            ]);
        }

        $booking = DB::transaction(function () use ($dto): Booking {
            $booking = Booking::where('reference', $dto->bookingReference)
                ->lockForUpdate()
                ->first();

            if (! $booking instanceof Booking) {
                throw ValidationException::withMessages([
                    'booking_reference' => ['Booking not found.'],
                ]);
            }

            // Idempotent replay if payment gateway retries a confirmed webhook
            if ($booking->status === BookingStatus::Confirmed) {
                return $booking;
            }

            if ($booking->status !== BookingStatus::Held) {
                throw ValidationException::withMessages([
                    'booking_reference' => ["Booking cannot be confirmed from '{$booking->status->value}' status."],
                ]);
            }

            if ($booking->hold_expires_at !== null && $booking->hold_expires_at->isPast()) {
                throw ValidationException::withMessages([
                    'booking_reference' => ['Seat hold has expired and can no longer be confirmed.'],
                ]);
            }

            $booking->status = BookingStatus::Confirmed;
            $booking->confirmed_at = CarbonImmutable::now();
            $booking->payment_reference = $dto->paymentReference;
            $booking->save();

            $booking->load(['user', 'event']);

            Mail::to($booking->user->email)
                ->queue((new BookingConfirmedMail($booking))->afterCommit());

            return $booking;
        }, 3);

        $booking->loadMissing('event');

        return $booking;
    }

    public function cancelBooking(Booking $booking): Booking
    {
        $cancelled = DB::transaction(function () use ($booking): Booking {
            /** @var Booking $lockedBooking */
            $lockedBooking = Booking::whereKey($booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            /** @var Event $lockedEvent */
            $lockedEvent = Event::whereKey($lockedBooking->event_id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($lockedBooking->status, [BookingStatus::Held, BookingStatus::Confirmed], true)) {
                throw ValidationException::withMessages([
                    'booking' => ["Booking in '{$lockedBooking->status->value}' status cannot be cancelled."],
                ]);
            }

            if (CarbonImmutable::now()->gte($lockedEvent->date->subHours(24))) {
                throw ValidationException::withMessages([
                    'booking' => ['Bookings cannot be cancelled within 24 hours of the event start time.'],
                ]);
            }

            $lockedBooking->status = BookingStatus::Cancelled;
            $lockedBooking->cancelled_at = CarbonImmutable::now();
            $lockedBooking->save();

            $lockedEvent->available_seats += $lockedBooking->seats;
            $lockedEvent->save();

            return $lockedBooking;
        }, 3);

        $cancelled->load('event');

        $this->waitlistService->notifyNextEligible($cancelled->event);

        return $cancelled;
    }

    public function releaseExpiredHolds(): int
    {
        $expiredIds = Booking::where('status', BookingStatus::Held)
            ->where('hold_expires_at', '<=', CarbonImmutable::now())
            ->pluck('id');

        $releasedCount = 0;
        $freedEvents = [];

        foreach ($expiredIds as $bookingId) {
            $releasedEvent = DB::transaction(function () use ($bookingId): ?Event {
                $booking = Booking::whereKey($bookingId)
                    ->lockForUpdate()
                    ->first();

                if (! $booking instanceof Booking || $booking->status !== BookingStatus::Held) {
                    return null;
                }

                if ($booking->hold_expires_at === null || $booking->hold_expires_at->isFuture()) {
                    return null;
                }

                /** @var Event $event */
                $event = Event::whereKey($booking->event_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $booking->status = BookingStatus::Expired;
                $booking->save();

                $event->available_seats += $booking->seats;
                $event->save();

                return $event;
            }, 3);

            if ($releasedEvent instanceof Event) {
                $releasedCount++;
                $freedEvents[$releasedEvent->id] = $releasedEvent;
            }
        }

        foreach ($freedEvents as $freedEvent) {
            $this->waitlistService->notifyNextEligible($freedEvent);
        }

        return $releasedCount;
    }
}
