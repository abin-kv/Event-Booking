<?php

declare(strict_types=1);

namespace App\Http\Requests\Waitlist;

use App\DTOs\Waitlist\JoinWaitlistDTO;
use Illuminate\Foundation\Http\FormRequest;

class JoinWaitlistRequest extends FormRequest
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
            'seats_requested' => ['sometimes', 'integer', 'min:1', 'max:10'],
        ];
    }

    public function toDto(): JoinWaitlistDTO
    {
        /** @var array{seats_requested?: int|string} $validated */
        $validated = $this->validated();

        return new JoinWaitlistDTO(
            seatsRequested: isset($validated['seats_requested']) ? (int) $validated['seats_requested'] : 1,
        );
    }
}
