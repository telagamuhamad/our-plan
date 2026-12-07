<?php

namespace App\Http\Resources\V1;

use App\Models\MeetingStory;
use App\Models\MeetingStoryPhoto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MeetingStory
 */
class MeetingStoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'meeting_id' => $this->meeting_id,
            'highlight' => $this->highlight,
            'author' => new UserResource($this->whenLoaded('author')),
            'is_mine' => (int) $this->user_id === (int) $request->user()->id,
            'photos' => $this->photos->map(fn (MeetingStoryPhoto $photo) => [
                'id' => $photo->id,
                'url' => $photo->url,
                'thumb_url' => $photo->thumb_url,
                'width' => $photo->width,
                'height' => $photo->height,
            ])->values(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
