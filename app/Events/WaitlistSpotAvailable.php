<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\WaitlistEntry;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Seats freed up and this waitlist entry was moved to "notified". Dispatched only once the
 * surrounding transaction commits.
 */
class WaitlistSpotAvailable implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly WaitlistEntry $entry,
    ) {}
}
