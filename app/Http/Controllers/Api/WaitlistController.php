<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Waitlist\JoinWaitlistRequest;
use App\Http\Resources\WaitlistEntryResource;
use App\Models\Event;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Services\WaitlistService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class WaitlistController extends Controller
{
    public function __construct(
        private readonly WaitlistService $waitlistService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        $entries = WaitlistEntry::with('event')
            ->where('user_id', $user->id)
            ->latest()
            ->paginate(15);

        return WaitlistEntryResource::collection($entries);
    }

    public function store(JoinWaitlistRequest $request, Event $event): JsonResponse
    {
        Gate::authorize('create', WaitlistEntry::class);

        /** @var User $user */
        $user = $request->user();

        $entry = $this->waitlistService->join($user, $event, $request->toDto());

        return response()->json([
            'message' => 'Added to event waitlist.',
            'data' => new WaitlistEntryResource($entry),
        ], 201);
    }

    public function destroy(WaitlistEntry $waitlistEntry): JsonResponse
    {
        Gate::authorize('delete', $waitlistEntry);

        $this->waitlistService->leave($waitlistEntry);

        return response()->json([
            'message' => 'Removed from event waitlist.',
        ]);
    }
}
