<?php

declare(strict_types=1);

namespace App\DTOs\Booking;

final readonly class PaymentWebhookDTO
{
    public function __construct(
        public string $bookingReference,
        public string $paymentReference,
        public string $status,
    ) {}
}
