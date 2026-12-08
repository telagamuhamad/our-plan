<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\GoalResource;
use App\Models\CoupleGoal;
use App\Models\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Goals bersama. Status diubah lewat PATCH (completed_at diisi/dikosongkan otomatis).
 * Menghapus goal ikut menghapus tugas-tugasnya (FK cascade).
 */
class GoalController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', CoupleGoal::class);
        $request->validate(['status' => ['sometimes', Rule::in(array_keys(CoupleGoal::getStatuses()))]]);

        $goals = CoupleGoal::query()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->orderByRaw("CASE status WHEN 'in_progress' THEN 0 WHEN 'pending' THEN 1 WHEN 'completed' THEN 2 ELSE 3 END")
            ->orderBy('target_date')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return GoalResource::collection($goals);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', CoupleGoal::class);

        $data = $this->validated($request);
        $goal = CoupleGoal::create([...$data, 'created_by' => $request->user()->id, ...$this->completion($data)]);

        Notification::toPartnerOf($request->user(), NotificationType::Goal, 'goal', ['title' => $goal->title], "/plans/goals/{$goal->id}");

        return (new GoalResource($goal->fresh()))->response()->setStatusCode(201);
    }

    public function show(CoupleGoal $goal): GoalResource
    {
        $this->authorize('view', $goal);

        return new GoalResource($goal);
    }

    public function update(Request $request, CoupleGoal $goal): GoalResource
    {
        $this->authorize('update', $goal);

        $data = $this->validated($request, partial: true);
        $goal->update([...$data, ...$this->completion($data, $goal)]);

        return new GoalResource($goal->fresh());
    }

    public function destroy(CoupleGoal $goal): Response
    {
        $this->authorize('delete', $goal);

        $goal->delete();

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
            'category' => ['sometimes', 'nullable', Rule::in(array_keys(CoupleGoal::getCategories()))],
            'target_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'status' => ['sometimes', Rule::in(array_keys(CoupleGoal::getStatuses()))],
        ]);
    }

    /**
     * completed_at mengikuti status.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function completion(array $data, ?CoupleGoal $goal = null): array
    {
        if (! isset($data['status'])) {
            return [];
        }

        if ($data['status'] === 'completed') {
            return ['completed_at' => $goal?->completed_at ?? now()];
        }

        return ['completed_at' => null];
    }
}
