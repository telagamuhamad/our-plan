<?php

namespace Database\Factories;

use App\Models\Couple;
use App\Models\CoupleGoal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CoupleGoal>
 */
class CoupleGoalFactory extends Factory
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
            'title' => fake()->sentence(3),
            'description' => fake()->sentence(),
            'category' => fake()->randomElement(['travel', 'financial', 'relationship', 'personal']),
            'target_date' => now()->addMonths(3)->toDateString(),
            'status' => 'pending',
            'created_by' => null,
        ];
    }

    /**
     * Attribute the goal to the couple's first user when not set.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (CoupleGoal $goal) {
            if ($goal->created_by === null) {
                $goal->created_by = $goal->couple->user_one_id;
                $goal->save();
            }
        });
    }

    /**
     * Indicate that the goal is in progress.
     */
    public function inProgress(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'in_progress',
        ]);
    }

    /**
     * Indicate that the goal is completed.
     */
    public function completed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'completed',
            'completed_at' => now(),
        ]);
    }
}
