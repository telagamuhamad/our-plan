<?php

namespace Database\Factories;

use App\Models\RecurringSaving;
use App\Models\Saving;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RecurringSaving>
 */
class RecurringSavingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'saving_id' => Saving::factory(),
            'user_id' => User::factory(),
            'frequency' => 'monthly',
            'amount' => fake()->numberBetween(1, 10) * 100000,
            'name' => fake()->words(2, true),
            'start_date' => now()->subMonth()->toDateString(),
            'next_run_date' => now()->addDays(10)->toDateString(),
            'last_run_date' => null,
            'end_date' => null,
            'is_active' => true,
            'paused_at' => null,
            'skip_count' => 0,
            'total_deposits' => 0,
            'total_deposited_amount' => 0,
        ];
    }

    /**
     * Indicate that the recurring saving is paused.
     */
    public function paused(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
            'paused_at' => now(),
        ]);
    }
}
