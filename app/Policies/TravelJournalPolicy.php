<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Jurnal: dilihat berdua, tapi hanya penulisnya yang boleh mengubah atau menghapus.
 */
class TravelJournalPolicy extends CoupleOwnedPolicy
{
    public function update(User $user, Model $model): bool
    {
        return $this->isAuthor($user, $model, 'user_id');
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->isAuthor($user, $model, 'user_id');
    }
}
