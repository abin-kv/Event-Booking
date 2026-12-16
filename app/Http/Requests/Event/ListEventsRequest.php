<?php

declare(strict_types=1);

namespace App\Http\Requests\Event;

use App\DTOs\Event\EventFilterDTO;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class ListEventsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'gte:min_price'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function toDto(): EventFilterDTO
    {
        /** @var array{
         *     search?: string|null,
         *     date_from?: string|null,
         *     date_to?: string|null,
         *     min_price?: int|float|string|null,
         *     max_price?: int|float|string|null,
         *     page?: int|string|null,
         *     per_page?: int|string|null
         * } $validated
         */
        $validated = $this->validated();

        return new EventFilterDTO(
            search: isset($validated['search']) && trim($validated['search']) !== '' ? trim($validated['search']) : null,
            dateFrom: isset($validated['date_from']) ? CarbonImmutable::parse($validated['date_from']) : null,
            dateTo: isset($validated['date_to']) ? CarbonImmutable::parse($validated['date_to']) : null,
            minPrice: isset($validated['min_price']) ? (float) $validated['min_price'] : null,
            maxPrice: isset($validated['max_price']) ? (float) $validated['max_price'] : null,
            page: isset($validated['page']) ? (int) $validated['page'] : 1,
            perPage: isset($validated['per_page']) ? (int) $validated['per_page'] : 15,
        );
    }
}
