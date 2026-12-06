<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\RecurringSavingResource;
use App\Models\RecurringSaving;
use App\Support\CoupleRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Setoran rutin. Jeda/lanjut lewat PATCH { "status": "paused"|"active" },
 * lewati satu jadwal lewat PATCH { "skip": true }.
 */
class RecurringSavingController extends Controller
{
    public const FREQUENCIES = ['daily', 'weekly', 'biweekly', 'monthly'];

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', RecurringSaving::class);
        $request->validate(['saving_id' => ['sometimes', 'integer']]);

        $items = RecurringSaving::query()
            ->when($request->filled('saving_id'), fn ($q) => $q->where('saving_id', $request->integer('saving_id')))
            ->orderByDesc('is_active')
            ->orderBy('next_run_date')
            ->paginate($this->perPage($request));

        return RecurringSavingResource::collection($items);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', RecurringSaving::class);

        $data = $request->validate([
            'saving_id' => ['required', 'integer', CoupleRules::exists('savings')],
            'name' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'integer', 'min:1000', 'max:999999999999'],
            'frequency' => ['required', Rule::in(self::FREQUENCIES)],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$request->user()->localToday()->toDateString()],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after:start_date'],
        ]);

        $item = RecurringSaving::create([
            ...$data,
            'user_id' => $request->user()->id,
            'next_run_date' => $data['start_date'],
            'is_active' => true,
        ]);

        return (new RecurringSavingResource($item->fresh()))->response()->setStatusCode(201);
    }

    public function show(RecurringSaving $recurringSaving): RecurringSavingResource
    {
        $this->authorize('view', $recurringSaving);

        return new RecurringSavingResource($recurringSaving);
    }

    public function update(Request $request, RecurringSaving $recurringSaving): RecurringSavingResource
    {
        $this->authorize('update', $recurringSaving);

        $data = $request->validate([
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'amount' => ['sometimes', 'integer', 'min:1000', 'max:999999999999'],
            'frequency' => ['sometimes', Rule::in(self::FREQUENCIES)],
            'end_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'status' => ['sometimes', Rule::in(['active', 'paused'])],
            'skip' => ['sometimes', 'accepted'],
        ]);

        $recurringSaving->update(collect($data)->only(['name', 'amount', 'frequency', 'end_date'])->all());

        if (($data['status'] ?? null) === 'paused' && $recurringSaving->paused_at === null) {
            $recurringSaving->pause();
        } elseif (($data['status'] ?? null) === 'active' && $recurringSaving->paused_at !== null) {
            $recurringSaving->resume();
        }

        if (isset($data['skip'])) {
            $recurringSaving->skip();
        }

        return new RecurringSavingResource($recurringSaving->fresh());
    }

    public function destroy(RecurringSaving $recurringSaving): Response
    {
        $this->authorize('delete', $recurringSaving);

        $recurringSaving->delete();

        return response()->noContent();
    }
}
