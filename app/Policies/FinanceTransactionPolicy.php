<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Catatan keuangan: dilihat berdua, tapi hanya pemiliknya yang boleh mengubah atau menghapus.
 */
class FinanceTransactionPolicy extends CoupleOwnedPolicy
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
