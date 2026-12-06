<?php

use App\Models\Couple;
use App\Models\SavingCategory;
use Illuminate\Support\Facades\DB;

/*
| Kategori tabungan: bawaan terlihat semua couple, buatan sendiri hanya
| couple pemiliknya (migration 2026_12_07_000500 + scope di model).
*/

function categoryScopeMigration(): object
{
    return require database_path('migrations/2026_12_07_000500_scope_saving_categories_and_fix_question_unique.php');
}

it('hides other couples custom categories in the legacy API', function () {
    [$other, $otherUser] = pairedCouple();
    $this->actingAs($otherUser);
    $foreign = SavingCategory::factory()->create(['name' => 'Punya orang']);
    auth()->forgetGuards();

    $default = SavingCategory::factory()->create(['is_default' => true, 'name' => 'Bawaan']);
    [, $me] = pairedCouple();
    $this->actingAs($me);

    $names = collect($this->getJson('/api/saving-categories')->assertOk()->json('categories'))->pluck('name');
    expect($names)->toContain('Bawaan')->not->toContain('Punya orang')
        ->and($foreign->fresh()->couple_id)->toBe($other->id)
        ->and($default->couple_id)->toBeNull();

    $this->putJson("/api/saving-categories/{$foreign->id}", ['name' => 'Diretas'])->assertNotFound();
    $this->deleteJson("/api/saving-categories/{$foreign->id}")->assertNotFound();

    auth()->forgetGuards();
    expect(SavingCategory::find($foreign->id)->name)->toBe('Punya orang');
});

it('backfills category owners from the savings that use them', function () {
    [$a, $b] = Couple::factory()->count(2)->create();
    $migration = categoryScopeMigration();
    $migration->down();

    $usedByB = DB::table('saving_categories')->insertGetId(['name' => 'Rumah', 'is_default' => false, 'created_at' => now(), 'updated_at' => now()]);
    $default = DB::table('saving_categories')->insertGetId(['name' => 'Darurat', 'is_default' => true, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('savings')->insert(['couple_id' => $b->id, 'user_id' => $b->user_one_id, 'name' => 'KPR', 'category_id' => $usedByB, 'created_at' => now(), 'updated_at' => now()]);

    $migration->up();

    expect((int) DB::table('saving_categories')->where('id', $usedByB)->value('couple_id'))->toBe($b->id)
        ->and((int) DB::table('savings')->where('name', 'KPR')->value('category_id'))->toBe($usedByB)
        ->and(DB::table('saving_categories')->where('id', $default)->value('couple_id'))->toBeNull();
});

it('stops instead of guessing the owner of an unused category', function () {
    Couple::factory()->count(2)->create();
    $migration = categoryScopeMigration();
    $migration->down();

    DB::table('saving_categories')->insert(['name' => 'Yatim', 'is_default' => false, 'created_at' => now(), 'updated_at' => now()]);

    expect(fn () => $migration->up())->toThrow(RuntimeException::class, 'Backfill saving_categories.couple_id berhenti');
});
