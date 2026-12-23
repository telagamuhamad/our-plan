<?php

namespace Database\Factories;

use App\Models\Couple;
use App\Models\FinancePocket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FinancePocket>
 */
class FinancePocketFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // Pemilik harus anggota couple: couple_id diturunkan darinya.
            'user_id' => fn () => Couple::factory()->create()->user_one_id,
            'name' => fake()->words(2, true),
            'icon' => '👛',
            'opening_balance' => 0,
        ];
    }
}
