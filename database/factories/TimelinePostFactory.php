<?php

namespace Database\Factories;

use App\Models\Couple;
use App\Models\TimelinePost;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TimelinePost>
 */
class TimelinePostFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'couple_id' => Couple::factory(),
            'user_id' => null,
            'post_type' => 'text',
            'content' => fake()->sentence(),
            'posted_at' => now(),
        ];
    }

    /**
     * Attribute the post to the couple's first user when not set.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (TimelinePost $post) {
            if ($post->user_id === null) {
                $post->user_id = $post->couple->user_one_id;
            }
        });
    }

    /**
     * Indicate a photo post.
     */
    public function photo(): static
    {
        return $this->state(fn (array $attributes) => [
            'post_type' => 'photo',
            'attachment_path' => 'posts/'.fake()->uuid().'.jpg',
            'attachment_mime_type' => 'image/jpeg',
            'attachment_size_bytes' => fake()->numberBetween(10000, 500000),
        ]);
    }
}
