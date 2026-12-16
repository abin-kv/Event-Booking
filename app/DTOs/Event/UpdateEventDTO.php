<?php

declare(strict_types=1);

namespace App\DTOs\Event;

use Carbon\CarbonImmutable;

final readonly class UpdateEventDTO
{
    public function __construct(
        public ?string $title = null,
        public ?string $venue = null,
        public ?CarbonImmutable $date = null,
        public ?int $totalSeats = null,
        public ?string $price = null,
    ) {}
}
