<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCouple;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Pemasukan atau pengeluaran harian dari satu pocket.
 * Ubah dan hapus lewat App\Services\FinanceService supaya saldo tabungan ikut benar.
 */
class FinanceTransaction extends Model
{
    use BelongsToCouple, HasFactory, SoftDeletes;

    public const SAVINGS = 'savings';

    /** Jenis per tipe; labelnya ada di resources/js/features/finance/categories.ts. */
    public const CATEGORIES = [
        'income' => ['salary', 'bonus', 'business', 'gift', 'other'],
        'expense' => ['food', 'groceries', 'transport', 'bills', 'shopping', 'health', 'entertainment', 'date', 'gift', self::SAVINGS, 'other'],
    ];

    protected $fillable = ['user_id', 'pocket_id', 'type', 'category', 'name', 'amount', 'transaction_date', 'saving_id'];

    protected $casts = ['amount' => 'integer', 'transaction_date' => 'date'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Termasuk pocket yang sudah dihapus: catatannya tetap ada di riwayat. */
    public function pocket(): BelongsTo
    {
        return $this->belongsTo(FinancePocket::class, 'pocket_id')->withTrashed();
    }

    /** Bukan saving(): nama itu dipakai Eloquent untuk event model. */
    public function targetSaving(): BelongsTo
    {
        return $this->belongsTo(Saving::class, 'saving_id')->withTrashed();
    }

    /** @param  string  $month  format Y-m */
    public function scopeInMonth(Builder $query, string $month): Builder
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $month);

        return $query
            ->where('transaction_date', '>=', $start->toDateString())
            ->where('transaction_date', '<', $start->addMonth()->toDateString());
    }

    /**
     * Couple pemilik data bila dibuat tanpa user login (user_id).
     */
    public function resolveCoupleIdFromOwner(): ?int
    {
        return static::coupleIdOf(User::class, $this->user_id);
    }
}
