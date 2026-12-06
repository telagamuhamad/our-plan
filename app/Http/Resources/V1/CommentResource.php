<?php

namespace App\Http\Resources\V1;

use App\Models\PostComment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PostComment
 */
class CommentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'moment_id' => $this->post_id,
            'content' => $this->content,
            'author' => new UserResource($this->whenLoaded('author')),
            'is_mine' => (int) $this->user_id === (int) $request->user()->id,
            'created_at' => ($this->commented_at ?? $this->created_at)?->toIso8601String(),
        ];
    }
}
