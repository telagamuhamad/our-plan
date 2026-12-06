<?php

namespace App\Http\Resources\V1;

use App\Models\TimelinePost;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Momen (tabel timeline_posts). Jenis di API: text | photo | voice.
 *
 * @mixin TimelinePost
 */
class MomentResource extends JsonResource
{
    public const TYPE_TO_API = ['text' => 'text', 'photo' => 'photo', 'voice_note' => 'voice'];

    public const TYPE_FROM_API = ['text' => 'text', 'photo' => 'photo', 'voice' => 'voice_note'];

    public function toArray(Request $request): array
    {
        $userId = $request->user()->id;

        return [
            'id' => $this->id,
            'type' => self::TYPE_TO_API[$this->post_type] ?? $this->post_type,
            'content' => $this->content,
            'media' => $this->hasAttachment() ? [
                'url' => $this->attachment_url,
                'thumb_url' => $this->thumb_url,
                'mime_type' => $this->attachment_mime_type,
                'size_bytes' => $this->attachment_size_bytes,
                'width' => $this->width,
                'height' => $this->height,
                'duration_ms' => $this->duration_ms,
            ] : null,
            'author' => new UserResource($this->whenLoaded('author')),
            'is_mine' => (int) $this->user_id === (int) $userId,
            'reactions' => $this->whenLoaded('reactions', fn () => [
                'summary' => $this->reactions->countBy('emoji')->all(),
                'mine' => $this->reactions->firstWhere('user_id', $userId)?->emoji,
            ]),
            'comments_count' => $this->whenCounted('comments'),
            'posted_at' => $this->posted_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
