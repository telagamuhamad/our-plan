<?php

namespace App\Http\Resources\V1;

use App\Models\CoupleTask;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Tugas. Di database penugasan disimpan sebagai user_one/user_two/both;
 * di API diterjemahkan relatif ke user login: me/partner/both.
 *
 * @mixin CoupleTask
 */
class TaskResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'goal_id' => $this->goal_id,
            'title' => $this->title,
            'description' => $this->description,
            'priority' => $this->priority,
            'due_date' => $this->due_date?->toDateString(),
            'assignee' => self::assigneeFor($request->user(), $this->assigned_to),
            'is_completed' => (bool) $this->is_completed,
            'completed_by' => $this->completed_by,
            'completed_at' => $this->completed_at?->toIso8601String(),
            'reminder_enabled' => (bool) $this->reminder_enabled,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /**
     * user_one/user_two/both → me/partner/both, dari sudut pandang $viewer.
     */
    public static function assigneeFor(User $viewer, string $assignedTo): string
    {
        if ($assignedTo === 'both') {
            return 'both';
        }

        $mySlot = $viewer->couple->isUserOne($viewer) ? 'user_one' : 'user_two';

        return $assignedTo === $mySlot ? 'me' : 'partner';
    }

    /**
     * me/partner/both → user_one/user_two/both.
     */
    public static function assignedToFor(User $viewer, string $assignee): string
    {
        if ($assignee === 'both') {
            return 'both';
        }

        $iAmOne = $viewer->couple->isUserOne($viewer);

        return ($assignee === 'me') === $iAmOne ? 'user_one' : 'user_two';
    }
}
