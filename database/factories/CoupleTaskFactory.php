<?php

namespace Database\Factories;

use App\Models\Couple;
use App\Models\CoupleTask;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CoupleTask>
 */
class CoupleTaskFactory extends Factory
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
            'goal_id' => null,
            'title' => fake()->sentence(3),
            'description' => fake()->sentence(),
            'priority' => 'medium',
            'due_date' => now()->addDays(7)->toDateString(),
            'assigned_to' => 'both',
            'is_completed' => false,
            'completed_by' => null,
            'completed_at' => null,
            'created_by' => null,
            'reminder_enabled' => false,
        ];
    }

    /**
     * Attribute the task to the couple's first user when not set.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (CoupleTask $task) {
            if ($task->created_by === null) {
                $task->created_by = $task->couple->user_one_id;
                $task->save();
            }
        });
    }

    /**
     * Indicate that the task is completed.
     */
    public function completed(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_completed' => true,
            'completed_at' => now(),
        ]);
    }
}
