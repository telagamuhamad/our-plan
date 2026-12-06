<?php

namespace App\Http\Resources\V1;

use App\Models\Saving;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Tabungan. Semua angka uang dalam rupiah utuh (integer).
 *
 * @mixin Saving
 */
class SavingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $remaining = $this->target_amount ? max(0, $this->target_amount - $this->current_amount) : null;
        $suggested = $this->daily_saving_needed;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'category_id' => $this->category_id,
            'category' => new SavingCategoryResource($this->whenLoaded('category')),
            'owner_id' => $this->user_id,
            'is_shared' => (bool) $this->is_shared,
            'target_amount' => $this->target_amount,
            'current_amount' => (int) $this->current_amount,
            'remaining_amount' => $remaining,
            'progress' => (float) $this->progress,
            'target_date' => $this->target_date?->toDateString(),
            'days_remaining' => $this->days_remaining,
            // Saran setoran per bulan agar target tercapai tepat waktu.
            'suggested_monthly_amount' => $suggested === null ? null : (int) ceil($suggested),
            'status' => $this->status,
            'is_completed' => $this->completed_at !== null,
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
