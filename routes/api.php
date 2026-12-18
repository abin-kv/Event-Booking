<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AdminReportController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\PaymentWebhookController;
use App\Http\Controllers\Api\SalesReportController;
use App\Http\Controllers\Api\WaitlistController;
use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Support\Facades\Route;

// Public auth endpoints (rate-limited)
Route::middleware('throttle:auth')->group(function (): void {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

// Public event discovery (cached) & signed poster download
Route::middleware('throttle:api')->group(function (): void {
    Route::get('/events', [EventController::class, 'index']);
    Route::get('/events/{event}', [EventController::class, 'show'])->whereNumber('event');
});

Route::get('/events/{event}/poster', [EventController::class, 'poster'])
    ->middleware('signed')
    ->whereNumber('event')
    ->name('events.poster');

// Payment provider webhook (HMAC-signed, no Sanctum token)
Route::post('/webhooks/payments', PaymentWebhookController::class)
    ->middleware('throttle:api');

// Protected Sanctum endpoints
Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/tokens', [AuthController::class, 'tokens']);
    Route::delete('/tokens/{tokenId}', [AuthController::class, 'revokeToken'])->whereNumber('tokenId');

    // Organiser event management
    Route::post('/events', [EventController::class, 'store']);
    Route::put('/events/{event}', [EventController::class, 'update'])->whereNumber('event');
    Route::patch('/events/{event}', [EventController::class, 'update'])->whereNumber('event');
    Route::post('/events/{event}/publish', [EventController::class, 'publish'])->whereNumber('event');
    Route::post('/events/{event}/poster', [EventController::class, 'uploadPoster'])->whereNumber('event');

    // Attendee bookings
    Route::get('/bookings', [BookingController::class, 'index']);
    Route::post('/bookings', [BookingController::class, 'store']);
    Route::get('/bookings/{booking}', [BookingController::class, 'show'])->whereNumber('booking');
    Route::post('/bookings/{booking}/cancel', [BookingController::class, 'cancel'])->whereNumber('booking');

    // Attendee waitlist
    Route::get('/waitlist', [WaitlistController::class, 'index']);
    Route::post('/events/{event}/waitlist', [WaitlistController::class, 'store'])->whereNumber('event');
    Route::delete('/waitlist/{waitlistEntry}', [WaitlistController::class, 'destroy'])->whereNumber('waitlistEntry');

    // Admin reporting
    Route::prefix('admin')
        ->middleware(EnsureUserIsAdmin::class)
        ->group(function (): void {
            Route::get('/reports/summary', [AdminReportController::class, 'summary']);

            // Queued CSV sales report: request, poll, download
            Route::post('/events/{event}/sales-reports', [SalesReportController::class, 'store'])->whereNumber('event');
            Route::get('/sales-reports/{salesReport}', [SalesReportController::class, 'show'])->whereNumber('salesReport');
            Route::get('/sales-reports/{salesReport}/download', [SalesReportController::class, 'download'])->whereNumber('salesReport');
        });
});
