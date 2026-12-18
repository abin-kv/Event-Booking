<?php

declare(strict_types=1);

namespace Tests\Feature\Events;

use App\Enums\BookingStatus;
use App\Enums\WaitlistStatus;
use App\Events\BookingConfirmed;
use App\Events\WaitlistSpotAvailable;
use App\Listeners\SendBookingConfirmationEmail;
use App\Listeners\SendWaitlistSpotAvailableEmail;
use App\Mail\BookingConfirmedMail;
use App\Models\Booking;
use App\Models\Event;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BookingEventsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{booking: Booking, payload: array<string, string>, headers: array<string, string>}
     */
    private function heldBookingWithSignedWebhook(): array
    {
        $booking = Booking::factory()->create([
            'user_id' => User::factory()->attendee()->create()->id,
            'event_id' => Event::factory()->create(['available_seats' => 10])->id,
            'status' => BookingStatus::Held,
        ]);

        $payload = [
            'booking_reference' => $booking->reference,
            'payment_reference' => 'PAY-EVT-001',
            'status' => 'succeeded',
        ];

        $signature = hash_hmac('sha256', json_encode($payload, JSON_THROW_ON_ERROR), 'whsec_test_secret_key_change_in_prod');

        return ['booking' => $booking, 'payload' => $payload, 'headers' => ['X-Signature' => $signature]];
    }

    #[Test]
    public function webhook_dispatches_booking_confirmed_exactly_once_even_when_replayed(): void
    {
        EventFacade::fake([BookingConfirmed::class]);

        ['booking' => $booking, 'payload' => $payload, 'headers' => $headers] = $this->heldBookingWithSignedWebhook();

        $this->postJson('/api/webhooks/payments', $payload, $headers)->assertOk();
        $this->postJson('/api/webhooks/payments', $payload, $headers)->assertOk();

        EventFacade::assertDispatchedTimes(BookingConfirmed::class, 1);
        EventFacade::assertDispatched(
            BookingConfirmed::class,
            fn (BookingConfirmed $event): bool => $event->booking->is($booking),
        );
    }

    #[Test]
    public function confirmation_email_is_sent_once_to_the_attendee(): void
    {
        Mail::fake();

        ['booking' => $booking, 'payload' => $payload, 'headers' => $headers] = $this->heldBookingWithSignedWebhook();

        $this->postJson('/api/webhooks/payments', $payload, $headers)->assertOk();
        $this->postJson('/api/webhooks/payments', $payload, $headers)->assertOk();

        Mail::assertSentCount(1);
        Mail::assertSent(BookingConfirmedMail::class, fn (BookingConfirmedMail $mail): bool => $mail->hasTo($booking->user->email));
    }

    #[Test]
    public function a_rejected_webhook_dispatches_nothing(): void
    {
        EventFacade::fake([BookingConfirmed::class]);

        ['booking' => $booking, 'payload' => $payload] = $this->heldBookingWithSignedWebhook();
        $booking->update(['hold_expires_at' => now()->subMinute()]);

        $this->postJson('/api/webhooks/payments', $payload, ['X-Signature' => hash_hmac('sha256', json_encode($payload, JSON_THROW_ON_ERROR), 'whsec_test_secret_key_change_in_prod')])
            ->assertUnprocessable();

        EventFacade::assertNotDispatched(BookingConfirmed::class);
    }

    #[Test]
    public function cancelling_a_booking_dispatches_waitlist_spot_available_for_the_first_entry(): void
    {
        EventFacade::fake([WaitlistSpotAvailable::class]);

        $holder = User::factory()->attendee()->create();
        $waiting = User::factory()->attendee()->create();

        $event = Event::factory()->create(['date' => now()->addDays(5), 'total_seats' => 2, 'available_seats' => 0]);
        $booking = Booking::factory()->confirmed()->create(['user_id' => $holder->id, 'event_id' => $event->id, 'seats' => 2]);
        $entry = WaitlistEntry::factory()->create([
            'user_id' => $waiting->id,
            'event_id' => $event->id,
            'seats_requested' => 2,
            'status' => WaitlistStatus::Waiting,
        ]);

        $this->actingAs($holder, 'sanctum')->postJson("/api/bookings/{$booking->id}/cancel")->assertOk();

        EventFacade::assertDispatchedTimes(WaitlistSpotAvailable::class, 1);
        EventFacade::assertDispatched(
            WaitlistSpotAvailable::class,
            fn (WaitlistSpotAvailable $e): bool => $e->entry->is($entry),
        );
    }

    #[Test]
    public function listeners_are_queued_after_commit_with_retry_settings(): void
    {
        foreach ([SendBookingConfirmationEmail::class, SendWaitlistSpotAvailableEmail::class] as $class) {
            $listener = new $class;

            $this->assertInstanceOf(ShouldQueue::class, $listener);
            $this->assertTrue($listener->afterCommit);
            $this->assertSame(3, $listener->tries);
            $this->assertSame([10, 60], $listener->backoff);
        }
    }
}
