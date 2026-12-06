<?php

namespace App\Http\Resources\V1;

use App\Models\Couple;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Couple
 */
class CoupleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $partner = $this->getPartner($viewer);

        return [
            'id' => $this->id,
            'status' => $this->status,
            'name' => $this->name,
            'together_since' => $this->together_since?->toDateString(),
            'days_together' => $this->daysTogether($viewer),
            // Kode undangan hanya perlu selama pairing belum aktif.
            'invite_code' => $this->when($this->isPending(), $this->invite_code),
            'confirmed_by_me' => $this->hasConfirmed($viewer),
            'confirmed_by_partner' => $partner ? $this->hasConfirmed($partner) : false,
            'partner' => $partner ? new UserResource($partner) : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
