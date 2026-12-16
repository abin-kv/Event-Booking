<?php

declare(strict_types=1);

namespace App\Http\Requests\Booking;

use App\DTOs\Booking\HoldBookingDTO;
use Illuminate\Foundation\Http\FormRequest;

class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'idempotency_key' => $this->header('Idempotency-Key'),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'event_id' => ['required', 'integer', 'exists:events,id'],
            'seats' => ['required', 'integer', 'min:1', 'max:10'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'idempotency_key.required' => 'The Idempotency-Key header is required.',
        ];
    }

    public function toDto(): HoldBookingDTO
    {
        /** @var array{event_id: int|string, seats: int|string, idempotency_key: string} $validated */
        $validated = $this->validated();

        return new HoldBookingDTO(
            eventId: (int) $validated['event_id'],
            seats: (int) $validated['seats'],
            idempotencyKey: trim($validated['idempotency_key']),
        );
    }
}
