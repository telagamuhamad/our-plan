<?php

namespace Database\Factories;

use App\Models\Couple;
use App\Models\Notification;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Notification>
 */
class NotificationFactory extends Factory
{
    /**
     * Allowed notification types (must match the notifications.type enum).
     */
    public const TYPES = [
        'reaction',
        'comment',
        'mention',
        'mood_check_in',
        'mood_update',
        'missing_you',
        'saving_milestone_25',
        'saving_milestone_50',
        'saving_milestone_75',
        'saving_milestone_100',
        'saving_overdue',
    ];

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => null,
            'couple_id' => Couple::factory(),
            'type' => fake()->randomElement(self::TYPES),
            'post_id' => null,
            'actor_id' => null,
            'message' => fake()->sentence(),
            'link' => null,
            'is_read' => false,
            'read_at' => null,
        ];
    }

    /**
     * Attribute the notification to the couple's users when not set.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (Notification $notification) {
            if ($notification->user_id === null) {
                $notification->user_id = $notification->couple->user_one_id;
            }

            if ($notification->actor_id === null) {
                $notification->actor_id = $notification->couple->user_two_id;
            }
        });
    }

    /**
     * Indicate a "missing you" notification (no dedicated table exists).
     */
    public function missingYou(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'missing_you',
        ]);
    }

    /**
     * Indicate that the notification has been read.
     */
    public function read(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_read' => true,
            'read_at' => now(),
        ]);
    }
}
