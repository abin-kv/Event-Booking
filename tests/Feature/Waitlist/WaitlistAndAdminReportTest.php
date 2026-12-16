<?php

declare(strict_types=1);

namespace Tests\Feature\Waitlist;

use App\Enums\BookingStatus;
use App\Enums\WaitlistStatus;
use App\Mail\WaitlistSpotAvailableMail;
use App\Models\Booking;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WaitlistAndAdminReportTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function waitlist_promotes_attendees_in_fifo_order_when_booking_is_cancelled(): void
    {
        Mail::fake();

        $holder = User::factory()->attendee()->create();
        $firstInLine = User::factory()->attendee()->create();
        $secondInLine = User::factory()->attendee()->create();

        $event = Event::factory()->create([
            'date' => now()->addDays(5),
            'total_seats' => 2,
            'available_seats' => 0,
        ]);

        $booking = Booking::factory()->confirmed()->create([
            'user_id' => $holder->id,
            'event_id' => $event->id,
            'seats' => 2,
        ]);

        $entryOne = $this->actingAs($firstInLine, 'sanctum')
            ->postJson("/api/events/{$event->id}/waitlist", ['seats_requested' => 2])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($secondInLine, 'sanctum')
            ->postJson("/api/events/{$event->id}/waitlist", ['seats_requested' => 2])
            ->assertCreated();

        // Holder cancels -> frees 2 seats -> firstInLine gets promoted
        $this->actingAs($holder, 'sanctum')
            ->postJson("/api/bookings/{$booking->id}/cancel")
            ->assertOk();

        $this->assertDatabaseHas('waitlist_entries', [
            'id' => $entryOne,
            'status' => WaitlistStatus::Notified->value,
        ]);

        Mail::assertQueued(WaitlistSpotAvailableMail::class, function (WaitlistSpotAvailableMail $mail) use ($firstInLine): bool {
            return $mail->hasTo($firstInLine->email);
        });

        Mail::assertNotQueued(WaitlistSpotAvailableMail::class, function (WaitlistSpotAvailableMail $mail) use ($secondInLine): bool {
            return $mail->hasTo($secondInLine->email);
        });
    }

    #[Test]
    public function admin_can_view_summary_report_and_non_admins_receive_forbidden(): void
    {
        $admin = User::factory()->admin()->create();
        $attendee = User::factory()->attendee()->create();

        $event = Event::factory()->create(['price' => 250.00]);
        Booking::factory()->confirmed()->create([
            'user_id' => $attendee->id,
            'event_id' => $event->id,
            'seats' => 2,
            'total_amount' => '500.00',
            'status' => BookingStatus::Confirmed,
        ]);

        $this->actingAs($attendee, 'sanctum')
            ->getJson('/api/admin/reports/summary')
            ->assertForbidden();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/reports/summary')
            ->assertOk()
            ->assertJsonPath('data.bookings.confirmed', 1)
            ->assertJsonPath('data.bookings.confirmed_seats', 2)
            ->assertJsonPath('data.bookings.confirmed_revenue', '500.00');
    }
}
