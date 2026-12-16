<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\BookingService;
use Illuminate\Console\Command;

class ExpireHeldBookingsCommand extends Command
{
    protected $signature = 'bookings:expire-holds';

    protected $description = 'Release expired seat holds back into event availability';

    public function handle(BookingService $bookingService): int
    {
        $released = $bookingService->releaseExpiredHolds();

        $this->info("Released {$released} expired booking hold(s).");

        return self::SUCCESS;
    }
}
