<?php

use App\Models\Couple;
use App\Models\Saving;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

/*
| Uang disimpan sebagai rupiah utuh (bigInteger), bukan decimal.
*/

function moneyMigration(): object
{
    return require database_path('migrations/2026_12_07_000200_convert_money_columns_to_integer.php');
}

it('returns money as integers in the api', function () {
    $couple = Couple::factory()->create();
    $saving = Saving::factory()->create([
        'user_id' => $couple->user_one_id,
        'target_amount' => 5000000,
        'current_amount' => 1250000,
    ]);
    Sanctum::actingAs($couple->userOne);

    $json = $this->getJson("/api/savings/show/{$saving->id}")->assertOk()->json('saving');

    expect($json['target_amount'])->toBe(5000000)
        ->and($json['current_amount'])->toBe(1250000);
});

it('rejects fractional rupiah amounts', function () {
    $couple = Couple::factory()->create();
    $saving = Saving::factory()->create(['user_id' => $couple->user_one_id]);
    Sanctum::actingAs($couple->userOne);

    $this->postJson("/api/savings/{$saving->id}/transactions", ['type' => 'deposit', 'amount' => 1000.5])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('amount');
});

it('converts whole decimal values to integers', function () {
    $couple = Couple::factory()->create();
    $migration = moneyMigration();
    $migration->down();

    $id = DB::table('savings')->insertGetId([
        'couple_id' => $couple->id,
        'user_id' => $couple->user_one_id,
        'name' => 'Lama',
        'target_amount' => '5000000.00',
        'current_amount' => '1250000.00',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $migration->up();

    $row = DB::table('savings')->where('id', $id)->first();
    expect((int) $row->target_amount)->toBe(5000000)
        ->and((int) $row->current_amount)->toBe(1250000);
});

it('stops instead of rounding when a fractional amount exists', function () {
    $couple = Couple::factory()->create();
    $migration = moneyMigration();
    $migration->down();

    DB::table('savings')->insert([
        'couple_id' => $couple->id,
        'user_id' => $couple->user_one_id,
        'name' => 'Pecahan',
        'target_amount' => '1000.50',
        'current_amount' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => $migration->up())
        ->toThrow(RuntimeException::class, 'savings.target_amount');
});
