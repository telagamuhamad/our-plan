<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Models\DatePlan;
use App\Models\Notification;
use App\Support\CoupleRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Jadwal teleponan / date. starts_at dikirim & disimpan sebagai UTC (ISO 8601);
 * PWA menampilkannya di zona waktu masing-masing.
 */
class DatePlanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['scope' => ['sometimes', Rule::in(['upcoming', 'past'])]]);
        // Yang sedang berlangsung (mulai ≤ 3 jam lalu) masih dianggap "akan datang".
        $cutoff = now()->subHours(3);
        $past = $request->input('scope') === 'past';

        $plans = DatePlan::query()
            ->when($past, fn ($q) => $q->where('starts_at', '<', $cutoff)->orderByDesc('starts_at'))
            ->when(! $past, fn ($q) => $q->where('starts_at', '>=', $cutoff)->orderBy('starts_at'))
            ->limit(50)
            ->get()
            ->map(fn (DatePlan $plan) => $this->present($plan));

        return response()->json(['data' => $plans]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $plan = DatePlan::create([...$this->validated($request), 'created_by' => $user->id]);

        if ($partner = $user->partner()) {
            Notification::create([
                'user_id' => $partner->id,
                'couple_id' => $plan->couple_id,
                'type' => NotificationType::DatePlan,
                'actor_id' => $user->id,
                'message' => __('api.date_plan.created', ['name' => $user->name, 'title' => $plan->title]),
                'link' => '/plans?tab=dates',
            ]);
        }

        return response()->json(['data' => $this->present($plan)], 201);
    }

    public function update(Request $request, DatePlan $datePlan): JsonResponse
    {
        $data = $this->validated($request, partial: true);
        if (isset($data['starts_at'])) {
            $datePlan->forceFill(['reminded_at' => null]);
        }
        $datePlan->update($data);

        return response()->json(['data' => $this->present($datePlan)]);
    }

    public function destroy(DatePlan $datePlan): Response
    {
        $datePlan->delete();

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function present(DatePlan $plan): array
    {
        return [
            'id' => $plan->id,
            'title' => $plan->title,
            'kind' => $plan->kind,
            'starts_at' => $plan->starts_at->toIso8601String(),
            'duration_minutes' => $plan->duration_minutes,
            'note' => $plan->note,
            'meeting_id' => $plan->meeting_id,
            'created_by' => $plan->created_by,
        ];
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';
        $data = $request->validate([
            'title' => [$required, 'string', 'max:100'],
            'kind' => ['sometimes', Rule::in(DatePlan::KINDS)],
            'starts_at' => [$required, 'date', 'after:now'],
            'duration_minutes' => ['sometimes', 'nullable', 'integer', 'min:5', 'max:1440'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'meeting_id' => ['sometimes', 'nullable', 'integer', CoupleRules::exists('meetings')],
        ]);

        if (isset($data['starts_at'])) {
            $data['starts_at'] = Carbon::parse($data['starts_at'])->utc();
        }

        return $data;
    }
}
