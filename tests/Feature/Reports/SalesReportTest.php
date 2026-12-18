<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\ReportStatus;
use App\Jobs\GenerateSalesReport;
use App\Models\Booking;
use App\Models\Event;
use App\Models\SalesReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SalesReportTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function admin_request_queues_a_report_and_returns_202(): void
    {
        Bus::fake();

        $admin = User::factory()->admin()->create();
        $event = Event::factory()->create();

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/events/{$event->id}/sales-reports")
            ->assertStatus(202)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.download_url', null);

        Bus::assertDispatched(GenerateSalesReport::class);
        $this->assertDatabaseHas('sales_reports', ['event_id' => $event->id, 'requested_by' => $admin->id]);
    }

    #[Test]
    public function only_admins_can_use_the_report_endpoints(): void
    {
        Bus::fake();

        $event = Event::factory()->create();
        $report = SalesReport::factory()->create(['event_id' => $event->id]);

        foreach ([User::factory()->attendee()->create(), User::factory()->organiser()->create()] as $user) {
            $this->actingAs($user, 'sanctum')->postJson("/api/admin/events/{$event->id}/sales-reports")->assertForbidden();
            $this->actingAs($user, 'sanctum')->getJson("/api/admin/sales-reports/{$report->id}")->assertForbidden();
            $this->actingAs($user, 'sanctum')->getJson("/api/admin/sales-reports/{$report->id}/download")->assertForbidden();
        }

        Bus::assertNothingDispatched();
    }

    #[Test]
    public function guests_cannot_request_a_report(): void
    {
        Bus::fake();

        $event = Event::factory()->create();

        $this->postJson("/api/admin/events/{$event->id}/sales-reports")->assertUnauthorized();
        Bus::assertNothingDispatched();
    }

    #[Test]
    public function job_writes_only_confirmed_bookings_across_chunks_and_escapes_formulas(): void
    {
        Storage::fake(SalesReport::DISK);

        $event = Event::factory()->create();
        $other = Event::factory()->create();

        foreach (range(1, 5) as $i) {
            Booking::factory()->confirmed()->create([
                'event_id' => $event->id,
                'user_id' => User::factory()->attendee()->create(['name' => $i === 1 ? '=HYPERLINK("x")' : "Buyer {$i}"]),
            ]);
        }
        Booking::factory()->create(['event_id' => $event->id]); // held
        Booking::factory()->confirmed()->create(['event_id' => $event->id, 'status' => 'cancelled']);
        Booking::factory()->confirmed()->create(['event_id' => $other->id]); // different event

        $report = SalesReport::factory()->create(['event_id' => $event->id]);

        // Chunk size 2 forces three chunks for five rows.
        (new GenerateSalesReport($report, chunkSize: 2))->handle();

        $report->refresh();
        $this->assertSame(ReportStatus::Completed, $report->status);
        $this->assertSame(5, $report->row_count);
        $this->assertNotNull($report->path);

        $lines = array_filter(explode("\n", Storage::disk(SalesReport::DISK)->get($report->path) ?? ''));
        $this->assertCount(6, $lines); // header + 5 confirmed
        $this->assertStringStartsWith('reference,confirmed_at', $lines[0]);
        $this->assertStringContainsString("'=HYPERLINK", implode("\n", $lines));
    }

    #[Test]
    public function download_is_409_until_ready_then_returns_the_csv(): void
    {
        Storage::fake(SalesReport::DISK);

        $admin = User::factory()->admin()->create();
        $event = Event::factory()->create();
        Booking::factory()->confirmed()->create(['event_id' => $event->id]);
        $report = SalesReport::factory()->create(['event_id' => $event->id]);

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/admin/sales-reports/{$report->id}/download")
            ->assertStatus(409);

        (new GenerateSalesReport($report))->handle();

        $this->actingAs($admin, 'sanctum')
            ->get("/api/admin/sales-reports/{$report->id}/download")
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/admin/sales-reports/{$report->id}")
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.row_count', 1);
    }

    #[Test]
    public function failed_handler_marks_the_report_failed(): void
    {
        $report = SalesReport::factory()->create();

        (new GenerateSalesReport($report))->failed(new \RuntimeException('boom'));

        $this->assertSame(ReportStatus::Failed, $report->fresh()?->status);
    }
}
