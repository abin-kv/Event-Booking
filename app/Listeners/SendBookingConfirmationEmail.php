<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\BookingConfirmed;
use App\Mail\BookingConfirmedMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendBookingConfirmationEmail implements ShouldQueue
{
    /**
     * Only push the queued listener once the database transaction has committed.
     */
    public bool $afterCommit = true;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60];

    public function handle(BookingConfirmed $event): void
    {
        $booking = $event->booking->loadMissing(['user', 'event']);

        Mail::to($booking->user->email)->send(new BookingConfirmedMail($booking));
    }

    public function failed(BookingConfirmed $event, Throwable $exception): void
    {
        Log::error('Booking confirmation email failed.', [
            'booking_id' => $event->booking->id,
            'error' => $exception->getMessage(),
        ]);
    }
}
