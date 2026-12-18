<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\SalesReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SalesReport
 */
class SalesReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event_id' => $this->event_id,
            'status' => $this->status->value,
            'row_count' => $this->row_count,
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'download_url' => $this->isReady() ? url("/api/admin/sales-reports/{$this->id}/download") : null,
        ];
    }
}
