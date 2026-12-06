<?php

namespace App\Policies;

use App\Models\PostComment;
use App\Models\User;

/**
 * Komentar momen: hanya penulisnya yang boleh menghapus.
 * Couple dicek lewat momennya (tabel komentar tidak punya couple_id).
 */
class PostCommentPolicy
{
    public function delete(User $user, PostComment $comment): bool
    {
        $post = $comment->post;

        return $post !== null
            && (int) $post->couple_id === (int) $user->couple_id
            && (int) $comment->user_id === (int) $user->id;
    }
}
