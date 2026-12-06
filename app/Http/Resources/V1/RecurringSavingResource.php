<?php

namespace App\Http\Resources\V1;

use App\Models\RecurringSaving;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Setoran rutin. status: active | paused | ended.
 *
 * @mixin RecurringSaving
 */
class RecurringSavingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $status = match (true) {
            ! $this->is_active => 'ended',
            $this->paused_at !== null => 'paused',
            default => 'active',
        };

        return [
            'id' => $this->id,
            'saving_id' => $this->saving_id,
            'name' => $this->name,
            'amount' => (int) $this->amount,
            'frequency' => $this->frequency,
            'status' => $status,
            'start_date' => $this->start_date?->toDateString(),
            'next_run_date' => $this->next_run_date?->toDateString(),
            'last_run_date' => $this->last_run_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'total_deposits' => (int) $this->total_deposits,
            'total_deposited_amount' => (int) $this->total_deposited_amount,
            'skip_count' => (int) $this->skip_count,
            'user_id' => $this->user_id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
