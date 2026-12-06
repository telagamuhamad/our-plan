<?php

namespace Database\Factories;

use App\Models\Saving;
use App\Models\SavingTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SavingTransaction>
 */
class SavingTransactionFactory extends Factory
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
            'type' => 'deposit',
            'amount' => fake()->numberBetween(1, 20) * 100000,
            'note' => fake()->sentence(),
            'actor_user_id' => User::factory(),
        ];
    }

    /**
     * Indicate a withdrawal transaction.
     */
    public function withdrawal(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'withdrawal',
        ]);
    }

    /**
     * Indicate a transfer transaction.
     */
    public function transfer(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'transfer',
        ]);
    }
}
