<?php

namespace Database\Factories;

use App\Models\Meeting;
use App\Models\Travel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Travel>
 */
class TravelFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'meeting_id' => Meeting::factory(),
            'destination' => fake()->city(),
            'visit_date' => now()->addDays(15)->toDateString(),
            'completed' => false,
        ];
    }

    /**
     * Indicate that the travel is not linked to a meeting.
     */
    public function standalone(): static
    {
        return $this->state(fn (array $attributes) => [
            'meeting_id' => null,
        ]);
    }

    /**
     * Indicate that the travel has been completed.
     */
    public function completed(): static
    {
        return $this->state(fn (array $attributes) => [
            'completed' => true,
        ]);
    }
}
