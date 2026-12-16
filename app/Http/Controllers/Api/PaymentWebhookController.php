<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Booking\PaymentWebhookRequest;
use App\Http\Resources\BookingResource;
use App\Services\BookingService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;

class PaymentWebhookController extends Controller
{
    public function __construct(
        private readonly BookingService $bookingService,
    ) {}

    public function __invoke(PaymentWebhookRequest $request): JsonResponse
    {
        try {
            $this->bookingService->verifyWebhookSignature(
                $request->getContent(),
                $request->header('X-Signature'),
            );
        } catch (AuthorizationException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 401);
        }

        $booking = $this->bookingService->handlePaymentWebhook($request->toDto());

        return response()->json([
            'message' => 'Payment processed and booking confirmed.',
            'data' => new BookingResource($booking),
        ]);
    }
}
