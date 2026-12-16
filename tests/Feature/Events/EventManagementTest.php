<?php

declare(strict_types=1);

namespace Tests\Feature\Events;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EventManagementTest extends TestCase
{
    use RefreshDatabase;

    private const string TINY_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    #[Test]
    public function organiser_can_create_upload_poster_access_signed_url_and_publish_event(): void
    {
        Storage::fake('local');

        $organiser = User::factory()->organiser()->create();

        $createResponse = $this->actingAs($organiser, 'sanctum')
            ->postJson('/api/events', [
                'title' => 'Kochi Tech Summit',
                'venue' => 'Grand Hyatt Kochi',
                'date' => now()->addDays(10)->toDateTimeString(),
                'total_seats' => 50,
                'price' => 299.50,
            ]);

        $createResponse->assertCreated()
            ->assertJsonPath('data.status', EventStatus::Draft->value)
            ->assertJsonPath('data.available_seats', 50);

        /** @var int $eventId */
        $eventId = $createResponse->json('data.id');

        $pngBinary = base64_decode(self::TINY_PNG_BASE64, true);
        self::assertIsString($pngBinary);

        $fakePng = UploadedFile::fake()->createWithContent('poster.png', $pngBinary);

        $uploadResponse = $this->actingAs($organiser, 'sanctum')
            ->post("/api/events/{$eventId}/poster", [
                'poster' => $fakePng,
            ], ['Accept' => 'application/json']);

        $uploadResponse->assertOk();

        /** @var string $signedPosterUrl */
        $signedPosterUrl = $uploadResponse->json('data.poster_url');
        self::assertNotEmpty($signedPosterUrl);

        // Unsigned request must fail with 403
        $this->getJson("/api/events/{$eventId}/poster")
            ->assertForbidden();

        // Valid signed URL must succeed
        $this->get($signedPosterUrl)
            ->assertOk();

        // Publish event
        $this->actingAs($organiser, 'sanctum')
            ->postJson("/api/events/{$eventId}/publish")
            ->assertOk()
            ->assertJsonPath('data.status', EventStatus::Published->value);
    }

    #[Test]
    public function spoofed_non_image_file_renamed_as_png_is_rejected(): void
    {
        Storage::fake('local');

        $organiser = User::factory()->organiser()->create();
        $event = Event::factory()->draft()->create(['organiser_id' => $organiser->id]);

        $spoofedFile = UploadedFile::fake()->createWithContent('malicious.png', '<?php echo "hacked"; ?>');

        $this->actingAs($organiser, 'sanctum')
            ->post("/api/events/{$event->id}/poster", [
                'poster' => $spoofedFile,
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['poster']);
    }

    #[Test]
    public function organiser_cannot_modify_or_publish_another_organisers_event(): void
    {
        $owner = User::factory()->organiser()->create();
        $otherOrganiser = User::factory()->organiser()->create();
        $event = Event::factory()->draft()->create(['organiser_id' => $owner->id]);

        $this->actingAs($otherOrganiser, 'sanctum')
            ->patchJson("/api/events/{$event->id}", ['price' => 10.00])
            ->assertForbidden();

        $this->actingAs($otherOrganiser, 'sanctum')
            ->postJson("/api/events/{$event->id}/publish")
            ->assertForbidden();
    }

    #[Test]
    public function public_listing_filters_published_events_and_invalidates_cache_on_update(): void
    {
        $published = Event::factory()->create([
            'title' => 'Kerala Developer Meetup',
            'venue' => 'Infopark Kochi',
            'price' => 150.00,
            'total_seats' => 40,
            'available_seats' => 40,
        ]);

        Event::factory()->draft()->create([
            'title' => 'Secret Draft Event',
        ]);

        // Initial cached fetch
        $this->getJson('/api/events?search=Kerala')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.available_seats', 40);

        // Update available_seats -> EventObserver increments cache version
        $published->update(['available_seats' => 25]);

        $this->getJson('/api/events?search=Kerala')
            ->assertOk()
            ->assertJsonPath('data.0.available_seats', 25);
    }
}
