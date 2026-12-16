<?php

declare(strict_types=1);

namespace App\Http\Requests\Booking;

use App\DTOs\Booking\PaymentWebhookDTO;
use Illuminate\Foundation\Http\FormRequest;

class PaymentWebhookRequest extends FormRequest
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
            'booking_reference' => ['required', 'string', 'max:32'],
            'payment_reference' => ['required', 'string', 'max:100'],
            'status' => ['required', 'string', 'max:50'],
        ];
    }

    public function toDto(): PaymentWebhookDTO
    {
        /** @var array{booking_reference: string, payment_reference: string, status: string} $validated */
        $validated = $this->validated();

        return new PaymentWebhookDTO(
            bookingReference: $validated['booking_reference'],
            paymentReference: $validated['payment_reference'],
            status: $validated['status'],
        );
    }
}
