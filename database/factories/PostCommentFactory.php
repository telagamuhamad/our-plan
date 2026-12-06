<?php

namespace Database\Factories;

use App\Models\PostComment;
use App\Models\TimelinePost;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PostComment>
 */
class PostCommentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'post_id' => TimelinePost::factory(),
            'user_id' => null,
            'content' => fake()->sentence(),
            'commented_at' => now(),
        ];
    }

    /**
     * Penulis default: pemilik momen.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (PostComment $comment) {
            if ($comment->user_id === null) {
                $comment->user_id = TimelinePost::withoutGlobalScopes()->whereKey($comment->post_id)->value('user_id');
            }
        });
    }
}
