<?php

namespace Database\Factories;

use App\Models\Couple;
use App\Models\DailyQuestion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DailyQuestion>
 */
class DailyQuestionFactory extends Factory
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
            'question_date' => today()->toDateString(),
            'question' => fake()->sentence().'?',
            'category' => fake()->randomElement(['romantic', 'fun', 'deep', 'future']),
            'answer_one' => null,
            'answered_by_one' => null,
            'answered_one_at' => null,
            'answer_two' => null,
            'answered_by_two' => null,
            'answered_two_at' => null,
            'answer_mode_one' => 'app',
            'answer_mode_two' => 'app',
        ];
    }

    /**
     * Mark the question as answered by the couple's first user.
     */
    public function answeredByFirstUser(): static
    {
        return $this->afterCreating(function (DailyQuestion $question) {
            $question->update([
                'answer_one' => fake()->sentence(),
                'answered_by_one' => $question->couple->user_one_id,
                'answered_one_at' => now(),
            ]);
        });
    }
}
