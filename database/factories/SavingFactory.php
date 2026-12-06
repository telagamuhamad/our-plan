<?php

namespace Database\Factories;

use App\Models\Couple;
use App\Models\Saving;
use App\Models\SavingCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Saving>
 */
class SavingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $target = fake()->numberBetween(1, 50) * 1000000;

        return [
            // Pemilik harus anggota couple: couple_id tabungan diturunkan darinya.
            'user_id' => fn () => Couple::factory()->create()->user_one_id,
            'category_id' => SavingCategory::factory(),
            'name' => fake()->words(2, true),
            'target_amount' => $target,
            'current_amount' => (int) round($target * fake()->randomFloat(2, 0, 0.9)),
            'is_shared' => false,
            'is_completed' => false,
            'target_date' => now()->addDays(30)->toDateString(),
            'completed_at' => null,
            'last_notified_milestone' => 0,
        ];
    }

    /**
     * Indicate that the saving's target date has passed without completion.
     */
    public function overdue(): static
    {
        return $this->state(fn (array $attributes) => [
            'target_date' => now()->subDays(5)->toDateString(),
            'completed_at' => null,
            'is_completed' => false,
        ]);
    }

    /**
     * Indicate that the saving has been completed.
     */
    public function completed(): static
    {
        return $this->state(fn (array $attributes) => [
            'completed_at' => now(),
            'is_completed' => true,
        ]);
    }

    /**
     * Indicate that the saving is a shared goal.
     */
    public function shared(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_shared' => true,
        ]);
    }
}
