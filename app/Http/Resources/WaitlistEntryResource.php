<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\WaitlistEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WaitlistEntry
 */
class WaitlistEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event_id' => $this->event_id,
            'event' => new EventResource($this->whenLoaded('event')),
            'user_id' => $this->user_id,
            'seats_requested' => $this->seats_requested,
            'status' => $this->status->value,
            'notified_at' => $this->notified_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
