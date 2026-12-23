<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\FinanceTransactionResource;
use App\Models\FinanceTransaction;
use App\Models\Notification;
use App\Models\User;
use App\Services\FinanceService;
use App\Support\CoupleRules;
use App\Support\FinanceOwner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Pemasukan dan pengeluaran harian. Pengeluaran berjenis "savings" wajib punya saving_id
 * dan otomatis menjadi setoran di tabungan itu (lihat FinanceService).
 */
class FinanceTransactionController extends Controller
{
    private const FIELDS = ['type', 'pocket_id', 'category', 'name', 'amount', 'transaction_date', 'saving_id'];

    public function __construct(private FinanceService $finance) {}

    /**
     * ?person=me|partner, ?month=YYYY-MM, ?pocket_id=
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', FinanceTransaction::class);
        $request->validate([
            'month' => ['sometimes', 'date_format:Y-m'],
            'pocket_id' => ['sometimes', 'integer'],
        ]);

        $transactions = FinanceTransaction::query()
            ->with(['pocket', 'targetSaving'])
            ->where('user_id', FinanceOwner::from($request)->id)
            ->when($request->filled('month'), fn ($q) => $q->inMonth((string) $request->input('month')))
            ->when($request->filled('pocket_id'), fn ($q) => $q->where('pocket_id', $request->integer('pocket_id')))
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return FinanceTransactionResource::collection($transactions);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', FinanceTransaction::class);

        $user = $request->user();
        $transaction = $this->finance->save(new FinanceTransaction(['user_id' => $user->id]), $this->validated($request), $user);
        $transaction->load(['pocket', 'targetSaving']);

        $this->notify($user, $transaction, match (true) {
            $transaction->type === 'income' => 'finance_income',
            $transaction->saving_id !== null => 'finance_saving',
            default => 'finance_expense',
        });

        return (new FinanceTransactionResource($transaction))->response()->setStatusCode(201);
    }

    public function update(Request $request, FinanceTransaction $transaction): FinanceTransactionResource
    {
        $this->authorize('update', $transaction);

        $transaction = $this->finance->save($transaction, $this->validated($request, $transaction), $request->user());
        $transaction->load(['pocket', 'targetSaving']);

        if ($transaction->wasChanged()) {
            $this->notify($request->user(), $transaction, 'finance_updated');
        }

        return new FinanceTransactionResource($transaction);
    }

    /**
     * Bila catatan ini setoran tabungan, saldo tabungannya ikut dikurangi.
     */
    public function destroy(Request $request, FinanceTransaction $transaction): Response
    {
        $this->authorize('delete', $transaction);

        $this->finance->delete($transaction, $request->user());
        $this->notify($request->user(), $transaction, 'finance_deleted');

        return response()->noContent();
    }

    private function notify(User $user, FinanceTransaction $transaction, string $key): void
    {
        Notification::toPartnerOf($user, NotificationType::FinanceActivity, $key, [
            'amount' => 'Rp'.number_format($transaction->amount, 0, ',', '.'),
            'title' => $transaction->name,
            'pocket' => $transaction->pocket?->name,
            'saving' => $transaction->targetSaving?->name,
        ], '/finance?person=partner&month='.$transaction->transaction_date->format('Y-m'));
    }

    /**
     * Saat mengubah sebagian field, sisanya diisi dari data sekarang supaya aturan
     * yang saling bergantung (tipe, jenis, tabungan) selalu dicek utuh.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?FinanceTransaction $current = null): array
    {
        $input = $request->only(self::FIELDS);

        if ($current !== null) {
            $input += [...$current->only(self::FIELDS), 'transaction_date' => $current->transaction_date->toDateString()];
        }

        $isSaving = ($input['category'] ?? null) === FinanceTransaction::SAVINGS;
        if (! $isSaving) {
            $input['saving_id'] = null;
        }

        // Pocket/tabungan yang sudah dihapus tidak bisa dipilih, kecuali memang sudah dipakai catatan ini.
        $samePocket = $current !== null && (string) ($current->pocket_id) === (string) $this->scalar($input['pocket_id'] ?? null);
        $sameSaving = $current?->saving_id !== null && (string) $current->saving_id === (string) $this->scalar($input['saving_id'] ?? null);

        return Validator::make($input, [
            'type' => ['required', Rule::in(array_keys(FinanceTransaction::CATEGORIES))],
            'pocket_id' => ['required', 'integer', ...($samePocket ? [] : [CoupleRules::exists('finance_pockets')->where('user_id', $request->user()->id)])],
            'category' => ['required', Rule::in(($input['type'] ?? null) === 'income' ? FinanceTransaction::CATEGORIES['income'] : FinanceTransaction::CATEGORIES['expense'])],
            'name' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'transaction_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.$request->user()->localToday()->toDateString()],
            'saving_id' => [Rule::requiredIf($isSaving), 'nullable', 'integer', ...($sameSaving ? [] : [CoupleRules::exists('savings')])],
        ], [
            'transaction_date.before_or_equal' => __('api.finance.future_date'),
        ], [
            'category' => 'jenis',
            'pocket_id' => 'pocket',
            'transaction_date' => 'tanggal',
        ])->validate();
    }

    private function scalar(mixed $value): string|int|null
    {
        return is_string($value) || is_int($value) ? $value : null;
    }
}
