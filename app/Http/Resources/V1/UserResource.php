<?php

namespace App\Http\Resources\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isMe = $request->user()?->is($this->resource) ?? false;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            // Email hanya untuk pemilik akun sendiri.
            'email' => $this->when($isMe, $this->email),
            'avatar_url' => $this->avatar_url,
            'timezone' => $this->timezone,
            'has_couple' => $this->when($isMe, $this->couple_id !== null),
            'has_active_couple' => $this->when($isMe, fn () => $this->hasActiveCouple()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
