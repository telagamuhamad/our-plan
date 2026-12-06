<?php

use App\Models\Couple;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "uses()" function to bind a different classes or traits.
|
*/

uses(
    TestCase::class,
    RefreshDatabase::class,
)->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing your tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use to
| assert different things about values. You may also extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * Couple aktif baru: [couple, userOne, userTwo].
 *
 * Catatan: buat data milik couple LAIN sebelum actingAs(), karena saat ada user
 * login couple_id data baru diisi dari user tersebut (BelongsToCouple).
 *
 * @return array{0: Couple, 1: User, 2: User}
 */
function pairedCouple(array $attributes = []): array
{
    $couple = Couple::factory()->create($attributes);

    return [$couple, $couple->userOne, $couple->userTwo];
}
