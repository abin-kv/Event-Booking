<?php

declare(strict_types=1);

namespace App\DTOs\Event;

use Carbon\CarbonImmutable;

final readonly class CreateEventDTO
{
    public function __construct(
        public string $title,
        public string $venue,
        public CarbonImmutable $date,
        public int $totalSeats,
        public string $price,
    ) {}
}
