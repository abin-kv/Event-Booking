<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Event\ListEventsRequest;
use App\Http\Requests\Event\StoreEventRequest;
use App\Http\Requests\Event\UpdateEventRequest;
use App\Http\Requests\Event\UploadPosterRequest;
use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Models\User;
use App\Services\EventService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EventController extends Controller
{
    public function __construct(
        private readonly EventService $eventService,
    ) {}

    public function index(ListEventsRequest $request): AnonymousResourceCollection
    {
        $events = $this->eventService->listPublished($request->toDto());

        return EventResource::collection($events);
    }

    public function store(StoreEventRequest $request): JsonResponse
    {
        Gate::authorize('create', Event::class);

        /** @var User $user */
        $user = $request->user();

        $event = $this->eventService->create($user, $request->toDto());

        return response()->json([
            'message' => 'Event created as draft.',
            'data' => new EventResource($event),
        ], 201);
    }

    public function show(Request $request, Event $event): EventResource
    {
        $user = $request->user('sanctum');

        if (! $event->isPublished()) {
            $canViewDraft = $user instanceof User
                && ($user->isAdmin() || $event->organiser_id === $user->id);

            if (! $canViewDraft) {
                abort(404, 'Event not found.');
            }
        }

        $event->load('organiser');

        return new EventResource($event);
    }

    public function update(UpdateEventRequest $request, Event $event): JsonResponse
    {
        Gate::authorize('update', $event);

        $updated = $this->eventService->update($event, $request->toDto());

        return response()->json([
            'message' => 'Event updated successfully.',
            'data' => new EventResource($updated),
        ]);
    }

    public function publish(Event $event): JsonResponse
    {
        Gate::authorize('publish', $event);

        $published = $this->eventService->publish($event);

        return response()->json([
            'message' => 'Event published successfully.',
            'data' => new EventResource($published),
        ]);
    }

    public function uploadPoster(UploadPosterRequest $request, Event $event): JsonResponse
    {
        Gate::authorize('uploadPoster', $event);

        /** @var UploadedFile $file */
        $file = $request->file('poster');

        $updated = $this->eventService->uploadPoster($event, $file);

        return response()->json([
            'message' => 'Event poster uploaded successfully.',
            'data' => new EventResource($updated),
        ]);
    }

    public function poster(Event $event): StreamedResponse
    {
        if ($event->poster_path === null || ! Storage::disk('local')->exists($event->poster_path)) {
            abort(404, 'Poster not found.');
        }

        return Storage::disk('local')->response($event->poster_path);
    }
}
