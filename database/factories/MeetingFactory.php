<?php

namespace Database\Factories;

use App\Models\Meeting;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Meeting>
 */
class MeetingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now()->addDays(10);

        return [
            'travelling_user_id' => User::factory(),
            'meeting_date' => $start->toDateString(),
            'start_date' => $start->toDateString(),
            'end_date' => $start->copy()->addDays(3)->toDateString(),
            'location' => fake()->city(),
            'is_departure_transport_ready' => false,
            'is_return_transport_ready' => false,
            'is_rest_place_ready' => false,
            'note' => fake()->sentence(),
        ];
    }
}
