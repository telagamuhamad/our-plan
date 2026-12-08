<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\SpecialDate;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Tanggal spesial, diurutkan menurut kejadian berikutnya di zona waktu user.
 */
class SpecialDateController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $items = SpecialDate::all()
            ->map(fn (SpecialDate $date) => self::present($date, $user))
            ->sortBy(fn (array $item) => $item['days_until'] ?? PHP_INT_MAX)
            ->values();

        return response()->json(['data' => $items]);
    }

    public function store(Request $request): JsonResponse
    {
        $date = SpecialDate::create([...$this->validated($request), 'created_by' => $request->user()->id]);

        Notification::toPartnerOf($request->user(), NotificationType::SpecialDate, 'special_date', ['title' => $date->title], '/us/dates');

        return response()->json(['data' => self::present($date, $request->user())], 201);
    }

    public function update(Request $request, SpecialDate $specialDate): JsonResponse
    {
        $specialDate->update($this->validated($request, partial: true));

        return response()->json(['data' => self::present($specialDate, $request->user())]);
    }

    public function destroy(SpecialDate $specialDate): Response
    {
        $specialDate->delete();

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    public static function present(SpecialDate $date, User $user): array
    {
        $today = $user->localToday()->startOfDay();
        $next = $date->nextOccurrence($today);

        return [
            'id' => $date->id,
            'title' => $date->title,
            'kind' => $date->kind,
            'date' => $date->date->toDateString(),
            'repeats_yearly' => $date->repeats_yearly,
            'next_date' => $next?->toDateString(),
            'days_until' => $next ? (int) $today->diffInDays($next) : null,
            'years' => $next ? $date->yearsAt($next) : null,
        ];
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'title' => [$required, 'string', 'max:100'],
            'date' => [$required, 'date_format:Y-m-d'],
            'kind' => ['sometimes', Rule::in(SpecialDate::KINDS)],
            'repeats_yearly' => ['sometimes', 'boolean'],
        ]);
    }
}
