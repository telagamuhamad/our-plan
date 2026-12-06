<?php

namespace App\Http\Resources\V1;

use App\Models\CoupleGoal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CoupleGoal
 */
class GoalResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'category' => $this->category,
            'status' => $this->status,
            'target_date' => $this->target_date?->toDateString(),
            'progress' => [
                'total_tasks' => (int) $this->total_tasks,
                'completed_tasks' => (int) $this->completed_tasks,
                'percentage' => (float) $this->progress_percentage,
            ],
            'created_by' => $this->created_by,
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
