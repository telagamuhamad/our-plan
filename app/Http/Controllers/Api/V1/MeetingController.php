<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MeetingResource;
use App\Models\Meeting;
use App\Models\Notification;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Ketemuan (tabel meetings), termasuk checklist persiapan.
 */
class MeetingController extends Controller
{
    /**
     * ?when=upcoming|past|all (default all). Upcoming urut terdekat dulu, lainnya terbaru dulu.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Meeting::class);
        $request->validate(['when' => ['sometimes', Rule::in(['upcoming', 'past', 'all'])]]);

        $today = $request->user()->localToday()->toDateString();

        $meetings = Meeting::query()
            ->withCount('travels')
            ->when($request->input('when') === 'upcoming', fn ($q) => $q->where('end_date', '>=', $today)->orderBy('start_date'))
            ->when($request->input('when') === 'past', fn ($q) => $q->where('end_date', '<', $today))
            ->when($request->input('when') !== 'upcoming', fn ($q) => $q->orderByDesc('start_date'))
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return MeetingResource::collection($meetings);
    }

    /**
     * Ketemuan terdekat yang belum selesai (untuk countdown). data: null bila tidak ada.
     */
    public function next(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Meeting::class);

        $meeting = Meeting::query()
            ->where('end_date', '>=', $request->user()->localToday()->toDateString())
            ->orderBy('start_date')
            ->first();

        return response()->json(['data' => $meeting ? new MeetingResource($meeting) : null]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Meeting::class);

        $meeting = Meeting::create($this->withLegacyDate($this->validated($request)));

        Notification::toPartnerOf($request->user(), NotificationType::Meeting, 'meeting', [
            'location' => $meeting->location,
            'date' => $meeting->start_date ? Carbon::parse($meeting->start_date)->translatedFormat('j M Y') : '-',
        ], "/plans/meetings/{$meeting->id}");

        return (new MeetingResource($meeting->fresh()))->response()->setStatusCode(201);
    }

    public function show(Meeting $meeting): MeetingResource
    {
        $this->authorize('view', $meeting);

        return new MeetingResource($meeting->loadCount('travels'));
    }

    public function update(Request $request, Meeting $meeting): MeetingResource
    {
        $this->authorize('update', $meeting);

        $data = $this->validated($request, partial: true);

        // end_date tidak boleh jatuh sebelum start_date yang sudah tersimpan.
        $start = $data['start_date'] ?? substr((string) $meeting->start_date, 0, 10);
        $end = $data['end_date'] ?? substr((string) $meeting->end_date, 0, 10);
        if ($start && $end && $end < $start) {
            throw ValidationException::withMessages([
                'end_date' => __('validation.after_or_equal', ['attribute' => __('validation.attributes.end_date'), 'date' => $start]),
            ]);
        }

        $meeting->update($this->withLegacyDate($data));

        return new MeetingResource($meeting->fresh()->loadCount('travels'));
    }

    public function destroy(Meeting $meeting): Response
    {
        $this->authorize('delete', $meeting);

        $meeting->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';
        $couple = $request->user()->couple;

        return $request->validate([
            'location' => [$required, 'string', 'max:255'],
            'start_date' => [$required, 'date_format:Y-m-d'],
            'end_date' => [$required, 'date_format:Y-m-d', $partial ? 'nullable' : 'after_or_equal:start_date'],
            'note' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'travelling_user_id' => ['sometimes', 'nullable', 'integer', Rule::in([$couple->user_one_id, $couple->user_two_id])],
            'is_departure_transport_ready' => ['sometimes', 'boolean'],
            'is_return_transport_ready' => ['sometimes', 'boolean'],
            'is_rest_place_ready' => ['sometimes', 'boolean'],
        ]);
    }

    /**
     * Kolom lama meeting_date masih dibaca halaman Blade; diisi sama dengan start_date.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withLegacyDate(array $data): array
    {
        if (isset($data['start_date'])) {
            $data['meeting_date'] = $data['start_date'];
        }

        return $data;
    }
}
