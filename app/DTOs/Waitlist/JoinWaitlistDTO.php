<?php

declare(strict_types=1);

namespace App\DTOs\Waitlist;

final readonly class JoinWaitlistDTO
{
    public function __construct(
        public int $seatsRequested,
    ) {}
}
