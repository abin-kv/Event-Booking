<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\WaitlistSpotAvailable;
use App\Mail\WaitlistSpotAvailableMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendWaitlistSpotAvailableEmail implements ShouldQueue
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

    public function handle(WaitlistSpotAvailable $event): void
    {
        $entry = $event->entry->loadMissing(['user', 'event']);

        Mail::to($entry->user->email)->send(new WaitlistSpotAvailableMail($entry));
    }

    public function failed(WaitlistSpotAvailable $event, Throwable $exception): void
    {
        Log::error('Waitlist notification email failed.', [
            'waitlist_entry_id' => $event->entry->id,
            'error' => $exception->getMessage(),
        ]);
    }
}
