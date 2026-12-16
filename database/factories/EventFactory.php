<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $totalSeats = fake()->numberBetween(50, 300);

        return [
            'organiser_id' => User::factory()->organiser(),
            'title' => fake()->sentence(3),
            'venue' => fake()->city().' Convention Center',
            'date' => now()->addDays(fake()->numberBetween(5, 60)),
            'total_seats' => $totalSeats,
            'available_seats' => $totalSeats,
            'price' => fake()->randomFloat(2, 10, 250),
            'poster_path' => null,
            'status' => EventStatus::Published,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => EventStatus::Draft,
        ]);
    }
}
