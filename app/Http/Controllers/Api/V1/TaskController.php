<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\TaskResource;
use App\Models\CoupleGoal;
use App\Models\CoupleTask;
use App\Models\Notification;
use App\Support\CoupleRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Tugas. Penugasan di API relatif ke user login: assignee = me | partner | both.
 * Menyelesaikan tugas lewat PATCH { "is_completed": true }.
 */
class TaskController extends Controller
{
    /**
     * Filter: ?assignee=me|partner|all, ?status=pending|completed, ?goal_id=.
     * "me" dan "partner" ikut menampilkan tugas "both".
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', CoupleTask::class);
        $request->validate([
            'assignee' => ['sometimes', Rule::in(['me', 'partner', 'all'])],
            'status' => ['sometimes', Rule::in(['pending', 'completed'])],
            'goal_id' => ['sometimes', 'integer'],
        ]);

        $user = $request->user();
        $assignee = $request->input('assignee', 'all');

        $tasks = CoupleTask::query()
            ->when($assignee !== 'all', fn ($q) => $q->whereIn('assigned_to', [
                'both', TaskResource::assignedToFor($user, $assignee),
            ]))
            ->when($request->input('status') === 'pending', fn ($q) => $q->where('is_completed', false))
            ->when($request->input('status') === 'completed', fn ($q) => $q->where('is_completed', true))
            ->when($request->filled('goal_id'), fn ($q) => $q->where('goal_id', $request->integer('goal_id')))
            ->orderBy('is_completed')
            ->orderByRaw('due_date IS NULL')
            ->orderBy('due_date')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return TaskResource::collection($tasks);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', CoupleTask::class);

        $user = $request->user();
        $data = $this->validated($request);

        $task = DB::transaction(function () use ($data, $user) {
            $task = CoupleTask::create([
                ...collect($data)->except(['assignee', 'is_completed'])->all(),
                'assigned_to' => TaskResource::assignedToFor($user, $data['assignee'] ?? 'both'),
                'created_by' => $user->id,
            ]);

            $this->applyCompletion($task, $data, $user);
            $this->refreshGoals($task->goal_id);

            return $task;
        });

        $assignee = $data['assignee'] ?? 'both';
        if ($assignee !== 'me') {
            Notification::toPartnerOf($user, NotificationType::Task, $assignee === 'both' ? 'task_both' : 'task', ['title' => $task->title], $this->taskLink($task));
        }

        return (new TaskResource($task->fresh()))->response()->setStatusCode(201);
    }

    public function show(CoupleTask $task): TaskResource
    {
        $this->authorize('view', $task);

        return new TaskResource($task);
    }

    public function update(Request $request, CoupleTask $task): TaskResource
    {
        $this->authorize('update', $task);

        $user = $request->user();
        $data = $this->validated($request, partial: true);

        DB::transaction(function () use ($task, $data, $user) {
            $previousGoal = $task->goal_id;

            $attributes = collect($data)->except(['assignee', 'is_completed'])->all();
            if (isset($data['assignee'])) {
                $attributes['assigned_to'] = TaskResource::assignedToFor($user, $data['assignee']);
            }

            $task->update($attributes);
            $this->applyCompletion($task, $data, $user);
            $this->refreshGoals($previousGoal, $task->goal_id);
        });

        return new TaskResource($task->fresh());
    }

    public function destroy(CoupleTask $task): Response
    {
        $this->authorize('delete', $task);

        $goalId = $task->goal_id;
        $task->delete();
        $this->refreshGoals($goalId);

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $partial = false): array
    {
        return $request->validate([
            'title' => [$partial ? 'sometimes' : 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'priority' => ['sometimes', Rule::in(['low', 'medium', 'high'])],
            'due_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'assignee' => ['sometimes', Rule::in(['me', 'partner', 'both'])],
            'goal_id' => ['sometimes', 'nullable', 'integer', CoupleRules::exists('couple_goals', softDeletes: false)],
            'reminder_enabled' => ['sometimes', 'boolean'],
            'is_completed' => ['sometimes', 'boolean'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function applyCompletion(CoupleTask $task, array $data, $user): void
    {
        if (! array_key_exists('is_completed', $data) || (bool) $data['is_completed'] === (bool) $task->is_completed) {
            return;
        }

        $task->update($data['is_completed']
            ? ['is_completed' => true, 'completed_by' => $user->id, 'completed_at' => now()]
            : ['is_completed' => false, 'completed_by' => null, 'completed_at' => null]);

        if ($data['is_completed']) {
            Notification::toPartnerOf($user, NotificationType::TaskCompleted, 'task_completed', ['title' => $task->title], $this->taskLink($task));
        }
    }

    private function taskLink(CoupleTask $task): string
    {
        return $task->goal_id ? "/plans/goals/{$task->goal_id}" : '/plans?tab=goals';
    }

    private function refreshGoals(?int ...$goalIds): void
    {
        foreach (array_unique(array_filter($goalIds)) as $goalId) {
            CoupleGoal::find($goalId)?->updateProgress();
        }
    }
}
