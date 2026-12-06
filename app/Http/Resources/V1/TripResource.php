<?php

namespace App\Http\Resources\V1;

use App\Models\Travel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Rencana jalan (tabel travels).
 *
 * @mixin Travel
 */
class TripResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'destination' => $this->destination,
            'visit_date' => $this->visit_date ? substr((string) $this->visit_date, 0, 10) : null,
            'completed' => (bool) $this->completed,
            'meeting_id' => $this->meeting_id,
            'meeting' => $this->whenLoaded('meeting', fn () => $this->meeting ? [
                'id' => $this->meeting->id,
                'location' => $this->meeting->location,
                'start_date' => $this->meeting->start_date ? substr((string) $this->meeting->start_date, 0, 10) : null,
            ] : null),
            'photos_count' => $this->whenCounted('photos'),
            'journals_count' => $this->whenCounted('journals'),
            'cover_thumb_url' => $this->whenLoaded('primaryPhoto', fn () => $this->primaryPhoto?->thumb_url),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
