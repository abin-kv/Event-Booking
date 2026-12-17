<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\Event\CreateEventDTO;
use App\DTOs\Event\EventFilterDTO;
use App\DTOs\Event\UpdateEventDTO;
use App\Enums\EventStatus;
use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Models\User;
use finfo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EventService
{
    private const array ALLOWED_IMAGE_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * Returns the paginated JSON payload (data, links, meta) as a plain array.
     *
     * Only plain arrays are cached: the cache config blocks unserialising PHP
     * objects (serializable_classes = false), so caching a paginator of models
     * comes back as __PHP_Incomplete_Class.
     *
     * @return array<string, mixed>
     */
    public function listPublished(EventFilterDTO $filter): array
    {
        $rawVersion = Cache::get('events:cache:version', 1);
        $version = is_numeric($rawVersion) ? (int) $rawVersion : 1;
        $cacheKey = "events:published:v{$version}:".$filter->toCacheKey();

        /** @var array<string, mixed> $payload */
        $payload = Cache::remember($cacheKey, now()->addMinutes(5), function () use ($filter): array {
            $query = Event::query()
                ->with('organiser')
                ->where('status', EventStatus::Published)
                ->orderBy('date');

            if ($filter->search !== null) {
                $escaped = addcslashes(mb_strtolower($filter->search), '%_\\');
                $term = "%{$escaped}%";

                $query->where(function (Builder $q) use ($term): void {
                    $q->whereRaw('LOWER(title) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(venue) LIKE ?', [$term]);
                });
            }

            if ($filter->dateFrom !== null) {
                $query->where('date', '>=', $filter->dateFrom);
            }

            if ($filter->dateTo !== null) {
                $query->where('date', '<=', $filter->dateTo);
            }

            if ($filter->minPrice !== null) {
                $query->where('price', '>=', $filter->minPrice);
            }

            if ($filter->maxPrice !== null) {
                $query->where('price', '<=', $filter->maxPrice);
            }

            $paginator = $query->paginate(perPage: $filter->perPage, page: $filter->page);

            return EventResource::collection($paginator)->response()->getData(true);
        });

        return $payload;
    }

    public function create(User $organiser, CreateEventDTO $dto): Event
    {
        return Event::create([
            'organiser_id' => $organiser->id,
            'title' => $dto->title,
            'venue' => $dto->venue,
            'date' => $dto->date,
            'total_seats' => $dto->totalSeats,
            'available_seats' => $dto->totalSeats,
            'price' => $dto->price,
            'status' => EventStatus::Draft,
        ]);
    }

    public function update(Event $event, UpdateEventDTO $dto): Event
    {
        $updates = [];

        if ($dto->title !== null) {
            $updates['title'] = $dto->title;
        }

        if ($dto->venue !== null) {
            $updates['venue'] = $dto->venue;
        }

        if ($dto->date !== null) {
            $updates['date'] = $dto->date;
        }

        if ($dto->price !== null) {
            $updates['price'] = $dto->price;
        }

        if ($dto->totalSeats !== null) {
            $bookedSeats = $event->total_seats - $event->available_seats;

            if ($dto->totalSeats < $bookedSeats) {
                throw ValidationException::withMessages([
                    'total_seats' => ["Total seats cannot be less than already reserved seats ({$bookedSeats})."],
                ]);
            }

            $updates['total_seats'] = $dto->totalSeats;
            $updates['available_seats'] = $dto->totalSeats - $bookedSeats;
        }

        if ($updates !== []) {
            $event->update($updates);
        }

        return $event->fresh() ?? $event;
    }

    public function publish(Event $event): Event
    {
        if ($event->status === EventStatus::Cancelled) {
            throw ValidationException::withMessages([
                'status' => ['A cancelled event cannot be published.'],
            ]);
        }

        $event->update(['status' => EventStatus::Published]);

        return $event->fresh() ?? $event;
    }

    public function uploadPoster(Event $event, UploadedFile $file): Event
    {
        $realPath = $file->getRealPath();

        if ($realPath === false) {
            throw ValidationException::withMessages([
                'poster' => ['Unable to read uploaded file.'],
            ]);
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->file($realPath);

        if (! is_string($detectedMime) || ! isset(self::ALLOWED_IMAGE_MIMES[$detectedMime]) || @getimagesize($realPath) === false) {
            throw ValidationException::withMessages([
                'poster' => ['Invalid image content. Only real JPEG, PNG, or WebP images are allowed.'],
            ]);
        }

        $extension = self::ALLOWED_IMAGE_MIMES[$detectedMime];
        $filename = Str::uuid()->toString().'.'.$extension;
        $storedPath = $file->storeAs('posters', $filename, 'local');

        if ($storedPath === false) {
            throw ValidationException::withMessages([
                'poster' => ['Failed to store poster image.'],
            ]);
        }

        if ($event->poster_path !== null) {
            Storage::disk('local')->delete($event->poster_path);
        }

        $event->update(['poster_path' => $storedPath]);

        return $event->fresh() ?? $event;
    }

    public function getSignedPosterUrl(Event $event): ?string
    {
        if ($event->poster_path === null) {
            return null;
        }

        return URL::temporarySignedRoute(
            'events.poster',
            now()->addMinutes(30),
            ['event' => $event->id],
        );
    }
}
