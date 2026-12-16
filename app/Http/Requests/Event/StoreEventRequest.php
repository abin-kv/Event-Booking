<?php

declare(strict_types=1);

namespace App\Http\Requests\Event;

use App\DTOs\Event\CreateEventDTO;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class StoreEventRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:255'],
            'venue' => ['required', 'string', 'max:255'],
            'date' => ['required', 'date', 'after:now'],
            'total_seats' => ['required', 'integer', 'min:1', 'max:100000'],
            'price' => ['required', 'numeric', 'min:0', 'max:999999.99'],
        ];
    }

    public function toDto(): CreateEventDTO
    {
        /** @var array{
         *     title: string,
         *     venue: string,
         *     date: string,
         *     total_seats: int|string,
         *     price: int|float|string
         * } $validated
         */
        $validated = $this->validated();

        return new CreateEventDTO(
            title: $validated['title'],
            venue: $validated['venue'],
            date: CarbonImmutable::parse($validated['date']),
            totalSeats: (int) $validated['total_seats'],
            price: number_format((float) $validated['price'], 2, '.', ''),
        );
    }
}
