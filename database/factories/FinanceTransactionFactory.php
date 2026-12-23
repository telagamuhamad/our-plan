<?php

namespace Database\Factories;

use App\Models\FinancePocket;
use App\Models\FinanceTransaction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FinanceTransaction>
 */
class FinanceTransactionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'pocket_id' => FinancePocket::factory(),
            'user_id' => fn (array $attributes) => FinancePocket::withoutGlobalScopes()->find($attributes['pocket_id'])->user_id,
            'type' => 'expense',
            'category' => 'food',
            'name' => fake()->words(2, true),
            'amount' => fake()->numberBetween(1, 20) * 10000,
            'transaction_date' => now()->toDateString(),
        ];
    }
}
