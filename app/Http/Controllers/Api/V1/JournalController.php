<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\JournalResource;
use App\Models\Notification;
use App\Models\TravelJournal;
use App\Support\CoupleRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Jurnal perjalanan. Dibaca berdua, diubah/dihapus hanya oleh penulisnya.
 */
class JournalController extends Controller
{
    public const MOODS = ['happy', 'excited', 'love', 'sad', 'tired', 'adventurous', 'relaxed', 'surprised'];

    /**
     * Filter: ?trip_id=, ?favorite=1, ?search=.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', TravelJournal::class);
        $request->validate([
            'trip_id' => ['sometimes', 'integer'],
            'favorite' => ['sometimes', 'boolean'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);

        $journals = TravelJournal::query()
            ->with('user')
            ->when($request->filled('trip_id'), fn ($q) => $q->where('travel_id', $request->integer('trip_id')))
            ->when($request->boolean('favorite'), fn ($q) => $q->favorites())
            ->search($request->input('search'))
            ->orderByDate()
            ->paginate($this->perPage($request));

        return JournalResource::collection($journals);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', TravelJournal::class);

        $journal = TravelJournal::create([...$this->validated($request), 'user_id' => $request->user()->id]);

        Notification::toPartnerOf($request->user(), NotificationType::Journal, 'journal', ['title' => $journal->title],
            $journal->travel_id ? "/plans/trips/{$journal->travel_id}" : '/plans?tab=trips');

        return (new JournalResource($journal->fresh()->load('user')))->response()->setStatusCode(201);
    }

    public function show(TravelJournal $journal): JournalResource
    {
        $this->authorize('view', $journal);

        return new JournalResource($journal->load('user'));
    }

    public function update(Request $request, TravelJournal $journal): JournalResource
    {
        $this->authorize('update', $journal);

        $journal->update($this->validated($request, partial: true));

        return new JournalResource($journal->fresh()->load('user'));
    }

    public function destroy(TravelJournal $journal): Response
    {
        $this->authorize('delete', $journal);

        $journal->delete();

        return response()->noContent();
    }

    /**
     * Tandai/lepas favorit. Boleh oleh keduanya (favorit milik bersama).
     */
    public function favorite(TravelJournal $journal): JournalResource
    {
        $this->authorize('view', $journal);

        $journal->update(['is_favorite' => ! $journal->is_favorite]);

        return new JournalResource($journal->fresh()->load('user'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        $data = $request->validate([
            'trip_id' => ['sometimes', 'nullable', 'integer', CoupleRules::exists('travels')],
            'title' => [$required, 'string', 'max:255'],
            'content' => [$required, 'string', 'max:20000'],
            'journal_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'mood' => ['sometimes', 'nullable', Rule::in(self::MOODS)],
            'weather' => ['sometimes', 'nullable', 'string', 'max:50'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        if (array_key_exists('trip_id', $data)) {
            $data['travel_id'] = $data['trip_id'];
            unset($data['trip_id']);
        }

        return $data;
    }
}
