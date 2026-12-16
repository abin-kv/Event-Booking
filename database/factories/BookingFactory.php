<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference' => 'BK-'.Str::upper(Str::random(10)),
            'user_id' => User::factory()->attendee(),
            'event_id' => Event::factory(),
            'seats' => 2,
            'total_amount' => '200.00',
            'status' => BookingStatus::Held,
            'idempotency_key' => Str::uuid()->toString(),
            'hold_expires_at' => now()->addMinutes(10),
            'confirmed_at' => null,
            'cancelled_at' => null,
            'payment_reference' => null,
        ];
    }

    public function confirmed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => BookingStatus::Confirmed,
            'confirmed_at' => now(),
            'payment_reference' => 'PAY-'.Str::upper(Str::random(12)),
        ]);
    }
}
