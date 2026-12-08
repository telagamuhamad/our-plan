<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\TripResource;
use App\Models\Notification;
use App\Models\Travel;
use App\Support\CoupleRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Rencana jalan (dulu "travels"). Menghubungkan ke ketemuan, mengubah tanggal,
 * dan menandai selesai semuanya lewat PATCH biasa.
 */
class TripController extends Controller
{
    /**
     * Filter: ?meeting_id=, ?unassigned=1, ?completed=0|1.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Travel::class);
        $request->validate([
            'meeting_id' => ['sometimes', 'integer'],
            'unassigned' => ['sometimes', 'boolean'],
            'completed' => ['sometimes', 'boolean'],
        ]);

        $trips = Travel::query()
            ->with(['meeting', 'primaryPhoto'])
            ->withCount(['photos', 'journals'])
            ->when($request->filled('meeting_id'), fn ($q) => $q->where('meeting_id', $request->integer('meeting_id')))
            ->when($request->boolean('unassigned'), fn ($q) => $q->whereNull('meeting_id'))
            ->when($request->has('completed'), fn ($q) => $q->where('completed', $request->boolean('completed')))
            ->orderByDesc('visit_date')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return TripResource::collection($trips);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Travel::class);

        $trip = Travel::create($this->validated($request));

        Notification::toPartnerOf($request->user(), NotificationType::Trip, 'trip', ['destination' => $trip->destination], "/plans/trips/{$trip->id}");

        return (new TripResource($this->loaded($trip)))->response()->setStatusCode(201);
    }

    public function show(Travel $trip): TripResource
    {
        $this->authorize('view', $trip);

        return new TripResource($this->loaded($trip));
    }

    public function update(Request $request, Travel $trip): TripResource
    {
        $this->authorize('update', $trip);

        $trip->update($this->validated($request, partial: true));

        return new TripResource($this->loaded($trip));
    }

    public function destroy(Travel $trip): Response
    {
        $this->authorize('delete', $trip);

        $trip->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $partial = false): array
    {
        return $request->validate([
            'destination' => [$partial ? 'sometimes' : 'required', 'string', 'max:255'],
            'visit_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'meeting_id' => ['sometimes', 'nullable', 'integer', CoupleRules::exists('meetings')],
            'completed' => ['sometimes', 'boolean'],
        ]);
    }

    private function loaded(Travel $trip): Travel
    {
        return $trip->fresh()->load(['meeting', 'primaryPhoto'])->loadCount(['photos', 'journals']);
    }
}
