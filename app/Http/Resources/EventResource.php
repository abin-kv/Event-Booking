<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Event;
use App\Services\EventService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Event
 */
class EventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organiser_id' => $this->organiser_id,
            'organiser' => new UserResource($this->whenLoaded('organiser')),
            'title' => $this->title,
            'venue' => $this->venue,
            'date' => $this->date->toISOString(),
            'total_seats' => $this->total_seats,
            'available_seats' => $this->available_seats,
            'price' => $this->price,
            'status' => $this->status->value,
            'poster_url' => app(EventService::class)->getSignedPosterUrl($this->resource),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
