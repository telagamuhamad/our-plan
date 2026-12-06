<?php

namespace App\Models\Concerns;

use App\Models\Couple;
use App\Models\Scopes\CoupleScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Data yang dimiliki satu couple (kolom couple_id).
 *
 * 1. Global scope CoupleScope: semua query otomatis dibatasi ke couple user
 *    yang login, sehingga data couple lain tidak bisa dibaca, diubah, atau
 *    dihapus (find() menghasilkan null / 404).
 * 2. Saat membuat data, couple_id diisi otomatis:
 *    - dari couple user yang login, atau bila tidak ada user login
 *      (console, queue, seeder, factory)
 *    - dari pemiliknya lewat resolveCoupleIdFromOwner() (mis. meeting → couple).
 *    Bila tetap kosong, database menolak (couple_id NOT NULL).
 *
 * Untuk sengaja melihat lintas couple (mis. command terjadwal yang
 * dijalankan saat ada user login), pakai withoutGlobalScope(CoupleScope::class).
 */
trait BelongsToCouple
{
    public static function bootBelongsToCouple(): void
    {
        static::addGlobalScope(new CoupleScope);

        static::creating(function (Model $model) {
            if ($model->couple_id !== null) {
                return;
            }

            $model->couple_id = CoupleScope::currentCoupleId()
                ?? $model->resolveCoupleIdFromOwner();
        });
    }

    public function couple(): BelongsTo
    {
        return $this->belongsTo(Couple::class);
    }

    /**
     * Couple pemilik data ini bila dibuat tanpa user login.
     * Model meng-override method ini sesuai relasi pemiliknya.
     */
    public function resolveCoupleIdFromOwner(): ?int
    {
        return null;
    }

    /**
     * Ambil couple_id dari baris induk tanpa global scope.
     *
     * @param  class-string<Model>  $modelClass
     */
    protected static function coupleIdOf(string $modelClass, mixed $id): ?int
    {
        if ($id === null) {
            return null;
        }

        $coupleId = $modelClass::query()
            ->withoutGlobalScopes()
            ->whereKey($id)
            ->value('couple_id');

        return $coupleId === null ? null : (int) $coupleId;
    }
}
