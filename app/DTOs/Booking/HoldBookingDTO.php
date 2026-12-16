<?php

declare(strict_types=1);

namespace App\DTOs\Booking;

final readonly class HoldBookingDTO
{
    public function __construct(
        public int $eventId,
        public int $seats,
        public string $idempotencyKey,
    ) {}
}
