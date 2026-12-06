<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Dasar semua policy data couple: resource hanya boleh disentuh anggota couple pemiliknya.
 *
 * Global scope BelongsToCouple sudah membuat data couple lain tidak ditemukan (404).
 * Policy ini lapisan kedua, dan tempat aturan tambahan (mis. hanya penulis yang boleh mengubah).
 */
abstract class CoupleOwnedPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->couple_id !== null;
    }

    public function create(User $user): bool
    {
        return $user->couple_id !== null;
    }

    public function view(User $user, Model $model): bool
    {
        return $this->sameCouple($user, $model);
    }

    public function update(User $user, Model $model): bool
    {
        return $this->sameCouple($user, $model);
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->sameCouple($user, $model);
    }

    protected function sameCouple(User $user, Model $model): bool
    {
        return $user->couple_id !== null && (int) $model->getAttribute('couple_id') === (int) $user->couple_id;
    }

    protected function isAuthor(User $user, Model $model, string $column = 'user_id'): bool
    {
        return $this->sameCouple($user, $model) && (int) $model->getAttribute($column) === (int) $user->id;
    }
}
