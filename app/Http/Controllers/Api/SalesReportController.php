<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\ReportStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\SalesReportResource;
use App\Jobs\GenerateSalesReport;
use App\Models\Event;
use App\Models\SalesReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin-only (the route group applies EnsureUserIsAdmin).
 */
class SalesReportController extends Controller
{
    /**
     * Queue a CSV report for the event; poll show() until it is completed.
     */
    public function store(Request $request, Event $event): JsonResponse
    {
        $report = SalesReport::query()->create([
            'event_id' => $event->id,
            'requested_by' => (int) $request->user()?->id,
            'status' => ReportStatus::Pending,
        ]);

        GenerateSalesReport::dispatch($report);

        return (new SalesReportResource($report))
            ->response()
            ->setStatusCode(202);
    }

    public function show(SalesReport $salesReport): SalesReportResource
    {
        return new SalesReportResource($salesReport);
    }

    public function download(SalesReport $salesReport): StreamedResponse|JsonResponse
    {
        if (! $salesReport->isReady() || $salesReport->path === null) {
            return response()->json(['message' => 'The report is not ready yet.'], 409);
        }

        $filename = sprintf(
            'sales-%s-%s.csv',
            Str::slug($salesReport->event->title),
            $salesReport->completed_at?->format('Y-m-d-His') ?? 'report',
        );

        return Storage::disk(SalesReport::DISK)->download($salesReport->path, $filename, ['Content-Type' => 'text/csv']);
    }
}
