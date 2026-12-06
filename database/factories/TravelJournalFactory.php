<?php

namespace Database\Factories;

use App\Models\Couple;
use App\Models\Travel;
use App\Models\TravelJournal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TravelJournal>
 */
class TravelJournalFactory extends Factory
{
    public function definition(): array
    {
        return [
            'travel_id' => Travel::factory(),
            'user_id' => null,
            'title' => fake()->sentence(3),
            'content' => fake()->paragraph(),
            'journal_date' => now()->toDateString(),
            'mood' => 'happy',
            'is_favorite' => false,
        ];
    }

    /**
     * Penulis default: user pertama couple pemilik perjalanan.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (TravelJournal $journal) {
            if ($journal->user_id === null) {
                $coupleId = Travel::withoutGlobalScopes()->whereKey($journal->travel_id)->value('couple_id');
                $journal->user_id = Couple::find($coupleId)?->user_one_id;
            }
        });
    }
}
