<?php

declare(strict_types=1);

namespace App\Http\Requests\Event;

use App\DTOs\Event\UpdateEventDTO;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class UpdateEventRequest extends FormRequest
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
            'title' => ['sometimes', 'string', 'max:255'],
            'venue' => ['sometimes', 'string', 'max:255'],
            'date' => ['sometimes', 'date', 'after:now'],
            'total_seats' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'price' => ['sometimes', 'numeric', 'min:0', 'max:999999.99'],
        ];
    }

    public function toDto(): UpdateEventDTO
    {
        /** @var array{
         *     title?: string,
         *     venue?: string,
         *     date?: string,
         *     total_seats?: int|string,
         *     price?: int|float|string
         * } $validated
         */
        $validated = $this->validated();

        return new UpdateEventDTO(
            title: $validated['title'] ?? null,
            venue: $validated['venue'] ?? null,
            date: isset($validated['date']) ? CarbonImmutable::parse($validated['date']) : null,
            totalSeats: isset($validated['total_seats']) ? (int) $validated['total_seats'] : null,
            price: isset($validated['price']) ? number_format((float) $validated['price'], 2, '.', '') : null,
        );
    }
}
