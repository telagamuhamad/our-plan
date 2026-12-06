<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Reference data — always seeded.
        $this->call(SavingCategorySeeder::class);

        // Demo data — never in production (spec §5.3.1 rule 4).
        if (app()->environment('production')) {
            $this->command?->warn('Production environment detected — demo data seeding skipped.');

            return;
        }

        $this->call(DemoSeeder::class);
    }
}
