<?php

namespace App\Http\Resources\V1;

use App\Models\TravelPhoto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TravelPhoto
 */
class TripPhotoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'trip_id' => $this->travel_id,
            'caption' => $this->caption,
            'order' => $this->order,
            'url' => $this->url,
            'thumb_url' => $this->thumb_url,
            'width' => $this->width,
            'height' => $this->height,
            'uploaded_by' => $this->uploaded_by,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
