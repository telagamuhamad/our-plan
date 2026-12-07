<?php

namespace App\Http\Resources\V1;

use App\Models\UserStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin UserStatus
 */
class StatusResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'user_id' => $this->user_id,
            'status' => $this->status,
            'emoji' => $this->emoji(),
            'label' => $this->label(),
            'note' => $this->note,
            'expires_at' => $this->expires_at->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
