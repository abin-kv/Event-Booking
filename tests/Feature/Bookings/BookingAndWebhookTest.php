<?php

declare(strict_types=1);

namespace Tests\Feature\Bookings;

use App\Enums\BookingStatus;
use App\Mail\BookingConfirmedMail;
use App\Models\Booking;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BookingAndWebhookTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function attendee_can_hold_seats_and_idempotency_key_prevents_duplicate_holds(): void
    {
        $attendee = User::factory()->attendee()->create();
        $event = Event::factory()->create([
            'total_seats' => 10,
            'available_seats' => 10,
            'price' => 100.00,
        ]);

        $first = $this->actingAs($attendee, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-key-123')
            ->postJson('/api/bookings', [
                'event_id' => $event->id,
                'seats' => 3,
            ]);

        $first->assertCreated()
            ->assertJsonPath('data.status', BookingStatus::Held->value)
            ->assertJsonPath('data.total_amount', '300.00');

        // Replay with identical Idempotency-Key returns 200 without deducting extra seats
        $replay = $this->actingAs($attendee, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-key-123')
            ->postJson('/api/bookings', [
                'event_id' => $event->id,
                'seats' => 3,
            ]);

        $replay->assertOk()
            ->assertJsonPath('data.id', $first->json('data.id'));

        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'available_seats' => 7,
        ]);
    }

    #[Test]
    public function booking_prevents_overselling_when_remaining_seats_are_insufficient(): void
    {
        $attendeeOne = User::factory()->attendee()->create();
        $attendeeTwo = User::factory()->attendee()->create();

        $event = Event::factory()->create([
            'total_seats' => 3,
            'available_seats' => 3,
        ]);

        $this->actingAs($attendeeOne, 'sanctum')
            ->withHeader('Idempotency-Key', 'race-1')
            ->postJson('/api/bookings', [
                'event_id' => $event->id,
                'seats' => 2,
            ])->assertCreated();

        $this->actingAs($attendeeTwo, 'sanctum')
            ->withHeader('Idempotency-Key', 'race-2')
            ->postJson('/api/bookings', [
                'event_id' => $event->id,
                'seats' => 2,
            ])->assertUnprocessable()
            ->assertJsonValidationErrors(['seats']);

        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'available_seats' => 1,
        ]);
    }

    #[Test]
    public function payment_webhook_verifies_hmac_signature_confirms_booking_and_queues_email(): void
    {
        Mail::fake();

        $attendee = User::factory()->attendee()->create();
        $event = Event::factory()->create(['available_seats' => 10]);
        $booking = Booking::factory()->create([
            'user_id' => $attendee->id,
            'event_id' => $event->id,
            'seats' => 2,
            'status' => BookingStatus::Held,
        ]);

        $payload = [
            'booking_reference' => $booking->reference,
            'payment_reference' => 'PAY-TEST-001',
            'status' => 'succeeded',
        ];

        // Invalid signature is rejected with 401
        $this->postJson('/api/webhooks/payments', $payload, [
            'X-Signature' => 'invalid-signature',
        ])->assertUnauthorized();

        $rawPayload = json_encode($payload, JSON_THROW_ON_ERROR);
        $validSignature = hash_hmac('sha256', $rawPayload, 'whsec_test_secret_key_change_in_prod');

        $this->postJson('/api/webhooks/payments', $payload, [
            'X-Signature' => $validSignature,
        ])->assertOk()
            ->assertJsonPath('data.status', BookingStatus::Confirmed->value);

        Mail::assertQueued(BookingConfirmedMail::class, function (BookingConfirmedMail $mail) use ($attendee): bool {
            return $mail->hasTo($attendee->email);
        });
    }

    #[Test]
    public function cancellation_succeeds_over_24_hours_before_event_and_fails_within_24_hours(): void
    {
        $attendee = User::factory()->attendee()->create();

        $futureEvent = Event::factory()->create([
            'date' => now()->addHours(48),
            'total_seats' => 20,
            'available_seats' => 18,
        ]);

        $cancellableBooking = Booking::factory()->confirmed()->create([
            'user_id' => $attendee->id,
            'event_id' => $futureEvent->id,
            'seats' => 2,
        ]);

        $this->actingAs($attendee, 'sanctum')
            ->postJson("/api/bookings/{$cancellableBooking->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', BookingStatus::Cancelled->value);

        $this->assertDatabaseHas('events', [
            'id' => $futureEvent->id,
            'available_seats' => 20,
        ]);

        // Event starting in 12 hours (< 24h cutoff)
        $imminentEvent = Event::factory()->create([
            'date' => now()->addHours(12),
            'total_seats' => 20,
            'available_seats' => 18,
        ]);

        $lockedBooking = Booking::factory()->confirmed()->create([
            'user_id' => $attendee->id,
            'event_id' => $imminentEvent->id,
            'seats' => 2,
        ]);

        $this->actingAs($attendee, 'sanctum')
            ->postJson("/api/bookings/{$lockedBooking->id}/cancel")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['booking']);
    }

    #[Test]
    public function expire_holds_command_releases_expired_bookings_and_restores_seats(): void
    {
        $event = Event::factory()->create([
            'total_seats' => 10,
            'available_seats' => 6,
        ]);

        $expiredHold = Booking::factory()->create([
            'event_id' => $event->id,
            'seats' => 4,
            'status' => BookingStatus::Held,
            'hold_expires_at' => now()->subMinute(),
        ]);

        $this->artisan('bookings:expire-holds')
            ->assertSuccessful();

        $this->assertDatabaseHas('bookings', [
            'id' => $expiredHold->id,
            'status' => BookingStatus::Expired->value,
        ]);

        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'available_seats' => 10,
        ]);
    }
}
