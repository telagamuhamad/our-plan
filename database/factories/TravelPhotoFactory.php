<?php

namespace Database\Factories;

use App\Models\Couple;
use App\Models\Travel;
use App\Models\TravelPhoto;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TravelPhoto>
 */
class TravelPhotoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'travel_id' => Travel::factory(),
            'uploaded_by' => null,
            'photo_path' => 'travel-photos/'.fake()->uuid().'.webp',
            'caption' => fake()->sentence(3),
            'order' => 0,
        ];
    }

    /**
     * Uploader default: user pertama couple pemilik perjalanan.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (TravelPhoto $photo) {
            if ($photo->uploaded_by === null) {
                $coupleId = Travel::withoutGlobalScopes()->whereKey($photo->travel_id)->value('couple_id');
                $photo->uploaded_by = Couple::find($coupleId)?->user_one_id;
            }
        });
    }
}
