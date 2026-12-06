<?php

namespace App\Policies;

use App\Models\Notification;
use App\Models\User;

/**
 * Notifikasi hanya milik penerimanya, bukan seluruh couple.
 */
class NotificationPolicy
{
    public function delete(User $user, Notification $notification): bool
    {
        return (int) $notification->user_id === (int) $user->id;
    }
}
