<?php

use App\Models\Couple;
use Illuminate\Support\Facades\DB;

/*
| Backfill couple_id untuk data lama (migration 2026_12_07_000000).
| Migration dijalankan mundur lalu maju lagi di atas data mentah.
*/

function coupleIdMigration(): object
{
    return require database_path('migrations/2026_12_07_000000_add_couple_id_to_legacy_tables.php');
}

function legacyRow(string $table, array $values): int
{
    return DB::table($table)->insertGetId($values + ['created_at' => now(), 'updated_at' => now()]);
}

it('backfills couple_id from owners and assigns orphans to the only couple', function () {
    $couple = Couple::factory()->create();
    $migration = coupleIdMigration();
    $migration->down();

    $meetingId = legacyRow('meetings', ['travelling_user_id' => $couple->user_one_id, 'location' => 'Bandung']);
    $travelId = legacyRow('travels', ['meeting_id' => $meetingId, 'destination' => 'Lembang']);
    $unassignedTravelId = legacyRow('travels', ['meeting_id' => null, 'destination' => 'Belum dijadwalkan']);
    $sharedSavingId = legacyRow('savings', ['user_id' => null, 'name' => 'Tabungan bersama']);
    $personalSavingId = legacyRow('savings', ['user_id' => $couple->user_two_id, 'name' => 'Pribadi']);
    $transactionId = legacyRow('saving_transactions', ['saving_id' => $personalSavingId, 'type' => 'deposit', 'amount' => 1000]);

    $migration->up();

    $coupleOf = fn (string $table, int $id) => (int) DB::table($table)->where('id', $id)->value('couple_id');

    expect([
        $coupleOf('meetings', $meetingId),
        $coupleOf('travels', $travelId),
        $coupleOf('travels', $unassignedTravelId),
        $coupleOf('savings', $sharedSavingId),
        $coupleOf('savings', $personalSavingId),
        $coupleOf('saving_transactions', $transactionId),
    ])->each->toBe($couple->id);
});

it('stops instead of guessing when orphans exist and there are several couples', function () {
    Couple::factory()->count(2)->create();
    $migration = coupleIdMigration();
    $migration->down();

    legacyRow('savings', ['user_id' => null, 'name' => 'Tanpa pemilik']);

    expect(fn () => $migration->up())
        ->toThrow(RuntimeException::class, 'Backfill couple_id berhenti');
});

it('is safe to run again after a stopped run', function () {
    [$first] = Couple::factory()->count(2)->create();
    $migration = coupleIdMigration();
    $migration->down();

    $orphanId = legacyRow('savings', ['user_id' => null, 'name' => 'Tanpa pemilik']);

    try {
        $migration->up();
    } catch (RuntimeException) {
        // Pemilik diisi manual, lalu migration diulang.
        DB::table('savings')->where('id', $orphanId)->update(['couple_id' => $first->id]);
    }

    $migration->up();

    expect((int) DB::table('savings')->where('id', $orphanId)->value('couple_id'))->toBe($first->id);
});
