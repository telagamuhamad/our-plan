<?php

namespace App\Services;

use App\Models\FinanceTransaction;
use App\Models\Saving;
use App\Models\SavingTransaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Menyimpan catatan keuangan harian sekaligus menjaga saldo tabungan.
 *
 * Pengeluaran berjenis "savings" punya satu setoran (SavingTransaction) di tabungan
 * tujuannya. Setiap ubah/hapus menghitung selisihnya di tabungan, dalam satu transaksi database.
 */
class FinanceService
{
    public function __construct(private SavingService $savings) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function save(FinanceTransaction $transaction, array $data, User $user): FinanceTransaction
    {
        [$transaction, $funded] = DB::transaction(function () use ($transaction, $data, $user) {
            $transaction = $this->lock($transaction)->fill($data);
            $funded = $this->syncSaving($transaction, $user);
            $transaction->save();

            return [$transaction, $funded];
        });

        if ($funded !== null) {
            $this->savings->checkMilestone($funded, $user);
            $funded->checkAndMarkCompleted();
        }

        return $transaction;
    }

    public function delete(FinanceTransaction $transaction, User $user): void
    {
        DB::transaction(function () use ($transaction, $user) {
            $transaction = $this->lock($transaction);
            $transaction->saving_id = null;
            $this->syncSaving($transaction, $user);
            $transaction->delete();
        });
    }

    /** Baca ulang dengan kunci, supaya dua request bersamaan tidak mengoreksi setoran yang sama dua kali. */
    private function lock(FinanceTransaction $transaction): FinanceTransaction
    {
        return $transaction->exists
            ? FinanceTransaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail()
            : $transaction;
    }

    /**
     * Samakan setoran di tabungan dengan catatan ini.
     *
     * @return Saving|null tabungan yang saldonya bertambah
     */
    private function syncSaving(FinanceTransaction $transaction, User $user): ?Saving
    {
        $deposit = $transaction->saving_transaction_id ? SavingTransaction::find($transaction->saving_transaction_id) : null;
        $targetId = $transaction->saving_id;

        $changes = [];
        if ($deposit !== null) {
            $changes[$deposit->saving_id] = -$deposit->amount;
        }
        if ($targetId !== null) {
            $changes[$targetId] = ($changes[$targetId] ?? 0) + $transaction->amount;
        }
        if ($changes === []) {
            return null;
        }

        // Urutan id yang tetap agar tidak deadlock. Tabungan yang sudah dihapus tetap ikut dikoreksi.
        $locked = Saving::withTrashed()->whereKey(array_keys($changes))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        foreach ($changes as $savingId => $change) {
            $this->changeBalance($locked[$savingId], $change);
        }

        if ($targetId === null) {
            $deposit?->delete();
            $transaction->saving_transaction_id = null;

            return null;
        }

        $deposit ??= new SavingTransaction(['type' => 'deposit', 'actor_user_id' => $user->id]);
        $deposit->fill(['saving_id' => $targetId, 'amount' => $transaction->amount, 'note' => $transaction->name]);
        if (! $deposit->exists || $transaction->isDirty('transaction_date')) {
            // Riwayat dan grafik tabungan memakai created_at, jadi ikut tanggal pengeluarannya.
            $deposit->created_at = $this->depositTime($transaction, $user);
        }
        $deposit->save();
        $transaction->saving_transaction_id = $deposit->id;

        return $changes[$targetId] > 0 ? $locked[$targetId] : null;
    }

    private function changeBalance(Saving $saving, int $change): void
    {
        $before = $saving->current_amount;
        $after = $before + $change;

        if ($change < 0 && $after < 0) {
            throw ValidationException::withMessages(['amount' => __('api.finance.saving_already_used', ['saving' => $saving->name])]);
        }

        $saving->current_amount = $after;

        // Koreksi membuat target tidak lagi terpenuhi: buka kembali tabungannya.
        if ($saving->completed_at !== null && $saving->target_amount && $before >= $saving->target_amount && $after < $saving->target_amount) {
            $saving->completed_at = null;
        }

        $saving->save();
    }

    private function depositTime(FinanceTransaction $transaction, User $user): CarbonImmutable
    {
        $today = $user->localToday();
        $date = $transaction->transaction_date->toDateString();

        return $date === $today->toDateString()
            ? CarbonImmutable::now()
            : CarbonImmutable::parse("{$date} 12:00", $today->getTimezone())->setTimezone(config('app.timezone'));
    }
}
