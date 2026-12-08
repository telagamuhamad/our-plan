<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\SavingResource;
use App\Http\Resources\V1\SavingTransactionResource;
use App\Models\Notification;
use App\Models\Saving;
use App\Models\SavingTransaction;
use App\Services\SavingService;
use App\Support\CoupleRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Setoran, penarikan, dan transfer antar tabungan.
 * Saldo dikunci (SELECT ... FOR UPDATE) supaya dua request bersamaan tidak membuat saldo minus.
 */
class SavingTransactionController extends Controller
{
    public function index(Request $request, Saving $saving): AnonymousResourceCollection
    {
        $this->authorize('view', $saving);

        $transactions = SavingTransaction::where('saving_id', $saving->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return SavingTransactionResource::collection($transactions);
    }

    public function store(Request $request, Saving $saving, SavingService $savings): JsonResponse
    {
        $this->authorize('update', $saving);

        $data = $request->validate([
            'type' => ['required', Rule::in(['deposit', 'withdrawal'])],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();

        [$transaction, $saving] = DB::transaction(function () use ($saving, $data, $user) {
            $locked = Saving::whereKey($saving->id)->lockForUpdate()->firstOrFail();

            if ($data['type'] === 'withdrawal' && $locked->current_amount < $data['amount']) {
                throw ValidationException::withMessages(['amount' => __('api.saving.insufficient_balance')]);
            }

            $transaction = SavingTransaction::create([
                'saving_id' => $locked->id,
                'type' => $data['type'],
                'amount' => $data['amount'],
                'note' => $data['note'] ?? null,
                'actor_user_id' => $user->id,
            ]);

            $data['type'] === 'deposit'
                ? $locked->increment('current_amount', $data['amount'])
                : $locked->decrement('current_amount', $data['amount']);

            return [$transaction, $locked->fresh()];
        });

        Notification::toPartnerOf($user, NotificationType::SavingActivity, $data['type'], [
            'amount' => 'Rp'.number_format($data['amount'], 0, ',', '.'),
            'saving' => $saving->name,
        ], "/savings/{$saving->id}");

        if ($data['type'] === 'deposit') {
            $savings->checkMilestone($saving, $user);
            $saving->checkAndMarkCompleted();
        }

        return response()->json(['data' => [
            'transaction' => new SavingTransactionResource($transaction),
            'saving' => new SavingResource($saving->fresh()->load('category')),
        ]], 201);
    }

    /**
     * Pindahkan saldo dari satu tabungan ke tabungan lain milik couple yang sama.
     */
    public function transfer(Request $request): JsonResponse
    {
        $data = $request->validate([
            'source_saving_id' => ['required', 'integer', CoupleRules::exists('savings')],
            'target_saving_id' => ['required', 'integer', 'different:source_saving_id', CoupleRules::exists('savings')],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
        ], [
            'target_saving_id.different' => __('api.saving.same_saving'),
        ]);

        $user = $request->user();

        [$source, $target] = DB::transaction(function () use ($data, $user) {
            // Kunci kedua baris dengan urutan id yang tetap agar tidak deadlock.
            $locked = Saving::whereKey([$data['source_saving_id'], $data['target_saving_id']])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $source = $locked[$data['source_saving_id']];
            $target = $locked[$data['target_saving_id']];

            $this->authorize('update', $source);
            $this->authorize('update', $target);

            if ($source->current_amount < $data['amount']) {
                throw ValidationException::withMessages(['amount' => __('api.saving.insufficient_balance')]);
            }

            $source->decrement('current_amount', $data['amount']);
            $target->increment('current_amount', $data['amount']);

            // Jenis "transfer" dipertahankan seperti data lama; arah terlihat dari catatan.
            SavingTransaction::create([
                'saving_id' => $source->id, 'type' => 'transfer', 'amount' => $data['amount'],
                'note' => 'Transfer ke '.$target->name, 'actor_user_id' => $user->id,
            ]);
            SavingTransaction::create([
                'saving_id' => $target->id, 'type' => 'transfer', 'amount' => $data['amount'],
                'note' => 'Transfer dari '.$source->name, 'actor_user_id' => $user->id,
            ]);

            return [$source->fresh(), $target->fresh()];
        });

        Notification::toPartnerOf($user, NotificationType::SavingActivity, 'transfer', [
            'amount' => 'Rp'.number_format($data['amount'], 0, ',', '.'),
            'from' => $source->name,
            'to' => $target->name,
        ], "/savings/{$target->id}");

        return response()->json(['data' => [
            'source' => new SavingResource($source->load('category')),
            'target' => new SavingResource($target->load('category')),
        ]], 201);
    }
}
