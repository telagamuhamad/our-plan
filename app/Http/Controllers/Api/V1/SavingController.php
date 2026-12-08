<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\SavingResource;
use App\Models\Notification;
use App\Models\Saving;
use App\Models\SavingTransaction;
use App\Support\CoupleRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Tabungan. Saldo (current_amount) hanya berubah lewat transaksi/transfer, bukan lewat PATCH.
 */
class SavingController extends Controller
{
    /**
     * Filter: ?status=active|completed, ?category_id=, ?due_within=N (tenggat dalam N hari).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Saving::class);
        $request->validate([
            'status' => ['sometimes', Rule::in(['active', 'completed'])],
            'category_id' => ['sometimes', 'integer'],
            'due_within' => ['sometimes', 'integer', 'min:1', 'max:3650'],
        ]);

        $today = $request->user()->localToday();

        $savings = Saving::query()
            ->with('category')
            ->when($request->input('status') === 'active', fn ($q) => $q->whereNull('completed_at'))
            ->when($request->input('status') === 'completed', fn ($q) => $q->whereNotNull('completed_at'))
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->integer('category_id')))
            ->when($request->filled('due_within'), fn ($q) => $q
                ->whereNull('completed_at')
                ->whereNotNull('target_date')
                ->whereDate('target_date', '>=', $today->toDateString())
                ->whereDate('target_date', '<=', $today->addDays($request->integer('due_within'))->toDateString())
                ->orderBy('target_date'))
            ->orderByRaw('completed_at IS NOT NULL')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return SavingResource::collection($savings);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Saving::class);

        $saving = Saving::create([...$this->validated($request), 'user_id' => $request->user()->id]);

        Notification::toPartnerOf($request->user(), NotificationType::SavingActivity, $saving->target_amount ? 'saving_created_target' : 'saving_created', [
            'saving' => $saving->name,
            'amount' => 'Rp'.number_format((int) $saving->target_amount, 0, ',', '.'),
        ], "/savings/{$saving->id}");

        return (new SavingResource($saving->fresh()->load('category')))->response()->setStatusCode(201);
    }

    public function show(Saving $saving): SavingResource
    {
        $this->authorize('view', $saving);

        return new SavingResource($saving->load('category'));
    }

    /**
     * Ubah data tabungan; { "completed": true|false } untuk menandai selesai.
     */
    public function update(Request $request, Saving $saving): SavingResource
    {
        $this->authorize('update', $saving);

        $data = $this->validated($request, partial: true);

        if (array_key_exists('completed', $data)) {
            $data['completed_at'] = $data['completed'] ? ($saving->completed_at ?? now()) : null;
            unset($data['completed']);
        }

        $saving->update($data);

        return new SavingResource($saving->fresh()->load('category'));
    }

    public function destroy(Saving $saving): Response
    {
        $this->authorize('delete', $saving);

        $saving->delete();

        return response()->noContent();
    }

    /**
     * Ringkasan tabungan berdua: total, jumlah per status, per kategori,
     * dan kontribusi masing-masing (kerja sama, bukan kompetisi).
     */
    public function summary(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Saving::class);

        $user = $request->user();
        $partner = $user->partner();
        $savings = Saving::with('category')->get();
        $today = $user->localToday()->toDateString();

        $deposits = SavingTransaction::query()
            ->where('type', 'deposit')
            ->selectRaw('actor_user_id, SUM(amount) as total')
            ->groupBy('actor_user_id')
            ->pluck('total', 'actor_user_id');

        return response()->json(['data' => [
            'total_saved' => (int) $savings->sum('current_amount'),
            'total_target' => (int) $savings->whereNotNull('target_amount')->sum('target_amount'),
            'counts' => [
                'active' => $savings->whereNull('completed_at')->count(),
                'completed' => $savings->whereNotNull('completed_at')->count(),
                'overdue' => $savings->filter(fn (Saving $s) => $s->completed_at === null && ! $s->is_shared
                    && $s->target_date !== null && $s->target_date->toDateString() < $today)->count(),
            ],
            'by_category' => $savings->groupBy(fn (Saving $s) => $s->category_id ?? 0)
                ->map(fn ($group) => [
                    'category_id' => $group->first()->category_id,
                    'name' => $group->first()->category?->name,
                    'total_saved' => (int) $group->sum('current_amount'),
                ])->values(),
            'contributions' => [
                'me' => (int) ($deposits[$user->id] ?? 0),
                'partner' => (int) ($partner ? ($deposits[$partner->id] ?? 0) : 0),
            ],
        ]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $partial = false): array
    {
        return $request->validate([
            'name' => [$partial ? 'sometimes' : 'required', 'string', 'max:255'],
            'is_shared' => ['sometimes', 'boolean'],
            // Wajib untuk tabungan bertarget; tabungan umum (is_shared) boleh tanpa target.
            'target_amount' => [
                $partial ? 'sometimes' : 'required_unless:is_shared,true',
                'nullable', 'integer', 'min:1', 'max:999999999999',
            ],
            'target_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'category_id' => ['sometimes', 'nullable', 'integer', CoupleRules::savingCategory()],
            'completed' => $partial ? ['sometimes', 'boolean'] : ['prohibited'],
        ]);
    }
}
