<?php

declare(strict_types=1);

namespace App\DTOs\Event;

use Carbon\CarbonImmutable;

final readonly class EventFilterDTO
{
    public function __construct(
        public ?string $search = null,
        public ?CarbonImmutable $dateFrom = null,
        public ?CarbonImmutable $dateTo = null,
        public ?float $minPrice = null,
        public ?float $maxPrice = null,
        public int $page = 1,
        public int $perPage = 15,
    ) {}

    public function toCacheKey(): string
    {
        $payload = json_encode([
            'search' => $this->search !== null ? mb_strtolower(trim($this->search)) : null,
            'date_from' => $this->dateFrom?->toISOString(),
            'date_to' => $this->dateTo?->toISOString(),
            'min_price' => $this->minPrice,
            'max_price' => $this->maxPrice,
            'page' => $this->page,
            'per_page' => $this->perPage,
        ], JSON_THROW_ON_ERROR);

        return md5($payload);
    }
}
