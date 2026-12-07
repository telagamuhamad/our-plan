<?php

namespace App\Http\Resources\V1;

use App\Models\Notification;
use App\Support\Push\NotificationPush;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Notification
 */
class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'message' => $this->message,
            'moment_id' => $this->post_id,
            // Rute PWA yang dibuka saat notifikasi diketuk.
            'path' => NotificationPush::path($this->resource),
            'actor' => new UserResource($this->whenLoaded('actor')),
            'is_read' => (bool) $this->is_read,
            'read_at' => $this->read_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
