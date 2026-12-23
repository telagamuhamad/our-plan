<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Pocket: dilihat berdua, tapi hanya pemiliknya yang boleh mengubah atau menghapus.
 */
class FinancePocketPolicy extends CoupleOwnedPolicy
{
    public function update(User $user, Model $model): bool
    {
        return $this->isAuthor($user, $model);
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->isAuthor($user, $model);
    }
}
