<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Booking\StoreBookingRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class BookingController extends Controller
{
    public function __construct(
        private readonly BookingService $bookingService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        $bookings = Booking::with('event')
            ->where('user_id', $user->id)
            ->latest()
            ->paginate(15);

        return BookingResource::collection($bookings);
    }

    public function store(StoreBookingRequest $request): JsonResponse
    {
        Gate::authorize('create', Booking::class);

        /** @var User $user */
        $user = $request->user();

        $result = $this->bookingService->holdSeats($user, $request->toDto());

        return response()->json([
            'message' => $result['replayed']
                ? 'Existing booking returned for idempotency key.'
                : 'Seats held for 10 minutes. Complete payment before hold expires.',
            'data' => new BookingResource($result['booking']),
        ], $result['replayed'] ? 200 : 201);
    }

    public function show(Booking $booking): BookingResource
    {
        Gate::authorize('view', $booking);

        $booking->load('event');

        return new BookingResource($booking);
    }

    public function cancel(Booking $booking): JsonResponse
    {
        Gate::authorize('cancel', $booking);

        $cancelled = $this->bookingService->cancelBooking($booking);

        return response()->json([
            'message' => 'Booking cancelled and seats released.',
            'data' => new BookingResource($cancelled),
        ]);
    }
}
