<?php

namespace App\Http\Resources\V1;

use App\Models\TravelJournal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TravelJournal
 */
class JournalResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'trip_id' => $this->travel_id,
            'title' => $this->title,
            'content' => $this->content,
            'journal_date' => $this->journal_date?->toDateString(),
            'mood' => $this->mood,
            'mood_emoji' => $this->mood ? $this->mood_emoji : null,
            'weather' => $this->weather,
            'location' => $this->location,
            'is_favorite' => (bool) $this->is_favorite,
            'author' => new UserResource($this->whenLoaded('user')),
            'is_mine' => (int) $this->user_id === (int) $request->user()->id,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
