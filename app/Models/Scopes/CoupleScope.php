<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Membatasi query ke data milik couple user yang sedang login.
 *
 * - Ada user login dengan couple   → WHERE couple_id = couple user.
 * - Ada user login tanpa couple    → tidak ada baris sama sekali.
 * - Tidak ada user login (console, queue, seeder) → tidak dibatasi.
 *
 * Auth::hasUser() dipakai (bukan Auth::user()) supaya scope tidak memicu
 * pembacaan session/token sendiri; route yang dilindungi middleware auth
 * sudah me-resolve user sebelum query apa pun dijalankan.
 */
class CoupleScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (! Auth::hasUser()) {
            return;
        }

        $coupleId = static::currentCoupleId();

        if ($coupleId === null) {
            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->where($model->qualifyColumn('couple_id'), $coupleId);
    }

    /**
     * Couple milik user yang sedang login, atau null.
     */
    public static function currentCoupleId(): ?int
    {
        if (! Auth::hasUser()) {
            return null;
        }

        $coupleId = Auth::user()->couple_id;

        return $coupleId === null ? null : (int) $coupleId;
    }
}
