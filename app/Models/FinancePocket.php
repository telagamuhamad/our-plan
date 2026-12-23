<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCouple;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Pocket keuangan harian milik satu orang (pasangan hanya bisa melihat).
 * Saldo = opening_balance + pemasukan - pengeluaran; pakai withTotals() sebelum membaca balance.
 */
class FinancePocket extends Model
{
    use BelongsToCouple, HasFactory, SoftDeletes;

    protected $fillable = ['user_id', 'name', 'icon', 'opening_balance'];

    protected $casts = ['opening_balance' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(FinanceTransaction::class, 'pocket_id');
    }

    public function scopeWithTotals(Builder $query): Builder
    {
        return $query
            ->withSum(['transactions as income_total' => fn ($q) => $q->where('type', 'income')], 'amount')
            ->withSum(['transactions as expense_total' => fn ($q) => $q->where('type', 'expense')], 'amount');
    }

    public function getBalanceAttribute(): int
    {
        return $this->opening_balance + (int) $this->income_total - (int) $this->expense_total;
    }

    /**
     * Couple pemilik data bila dibuat tanpa user login (user_id).
     */
    public function resolveCoupleIdFromOwner(): ?int
    {
        return static::coupleIdOf(User::class, $this->user_id);
    }
}
