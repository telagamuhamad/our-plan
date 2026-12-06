<?php

namespace Database\Factories;

use App\Models\Couple;
use App\Models\DailyMoodCheckIn;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DailyMoodCheckIn>
 */
class DailyMoodCheckInFactory extends Factory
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
            'mood' => fake()->randomElement(['happy', 'sad', 'angry', 'loved', 'tired', 'anxious', 'excited']),
            'note' => fake()->sentence(),
            'check_in_date' => today()->toDateString(),
            'check_in_time' => now()->format('H:i:s'),
            'is_updated' => false,
        ];
    }

    /**
     * Attribute the check-in to the couple's first user when not set.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (DailyMoodCheckIn $checkIn) {
            if ($checkIn->user_id === null) {
                $checkIn->user_id = $checkIn->couple->user_one_id;
            }
        });
    }
}
