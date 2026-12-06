<?php

namespace App\Policies;

use App\Models\SavingCategory;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Kategori tabungan: bawaan terlihat semua orang tapi terkunci;
 * kategori buatan sendiri hanya untuk couple pemiliknya.
 */
class SavingCategoryPolicy
{
    public function view(User $user, SavingCategory $category): bool
    {
        return $category->couple_id === null || (int) $category->couple_id === (int) $user->couple_id;
    }

    public function create(User $user): bool
    {
        return $user->couple_id !== null;
    }

    public function update(User $user, SavingCategory $category): Response
    {
        return $category->isEditableBy($user)
            ? Response::allow()
            : Response::deny(__('api.saving.default_category_locked'));
    }

    public function delete(User $user, SavingCategory $category): Response
    {
        return $this->update($user, $category);
    }
}
