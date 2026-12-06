<?php

namespace Database\Factories;

use App\Models\Couple;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Couple>
 */
class CoupleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'invite_code' => strtoupper(Str::random(6)),
            'user_one_id' => null,
            'user_two_id' => null,
            'status' => 'active',
            'user_one_confirmed_at' => now(),
            'user_two_confirmed_at' => now(),
        ];
    }

    /**
     * Create the couple's two confirmed users after the couple is created.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Couple $couple) {
            if ($couple->user_one_id === null) {
                $one = User::factory()->create(['couple_id' => $couple->id]);
                $couple->user_one_id = $one->id;
            }

            if ($couple->user_two_id === null) {
                $two = User::factory()->create(['couple_id' => $couple->id]);
                $couple->user_two_id = $two->id;
            }

            $couple->save();
        });
    }

    /**
     * Indicate that the couple is still pending (not yet confirmed by both).
     */
    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'pending',
            'user_one_confirmed_at' => now(),
            'user_two_confirmed_at' => null,
        ]);
    }
}
