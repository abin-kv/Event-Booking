<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminReportRequest;
use App\Services\AdminReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class AdminReportController extends Controller
{
    public function __construct(
        private readonly AdminReportService $adminReportService,
    ) {}

    public function summary(AdminReportRequest $request): JsonResponse
    {
        /** @var array{from?: string|null, to?: string|null} $validated */
        $validated = $request->validated();

        $from = isset($validated['from']) ? CarbonImmutable::parse($validated['from']) : null;
        $to = isset($validated['to']) ? CarbonImmutable::parse($validated['to']) : null;

        return response()->json([
            'data' => $this->adminReportService->generateSummary($from, $to),
        ]);
    }
}
