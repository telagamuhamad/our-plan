<?php

namespace App\Support;

use App\Models\Scopes\CoupleScope;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Aturan validasi yang sadar couple.
 *
 * Rule "exists" bawaan Laravel memakai query builder biasa (tanpa global scope),
 * sehingga ID milik couple lain akan dianggap valid. Pakai ini untuk semua FK dari input.
 */
class CoupleRules
{
    public static function exists(string $table, bool $softDeletes = true): Exists
    {
        $rule = Rule::exists($table, 'id')->where('couple_id', CoupleScope::currentCoupleId() ?? 0);

        return $softDeletes ? $rule->whereNull('deleted_at') : $rule;
    }

    /**
     * Kategori tabungan yang boleh dipakai: bawaan atau milik couple sendiri.
     */
    public static function savingCategory(): Exists
    {
        $coupleId = CoupleScope::currentCoupleId() ?? 0;

        return Rule::exists('saving_categories', 'id')
            ->whereNull('deleted_at')
            ->where(fn ($query) => $query->whereNull('couple_id')->orWhere('couple_id', $coupleId));
    }
}
