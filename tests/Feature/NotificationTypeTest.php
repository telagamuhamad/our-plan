<?php

use App\Enums\NotificationType;
use App\Models\Couple;
use App\Models\Notification;
use Illuminate\Support\Facades\DB;

it('stores every known notification type', function (NotificationType $type) {
    $notification = Notification::factory()->create(['type' => $type->value]);

    expect($notification->fresh()->type)->toBe($type->value)
        ->and($notification->fresh()->typeEnum())->toBe($type);
})->with(NotificationType::cases());

it('accepts an enum instance and stores its value', function () {
    $notification = Notification::factory()->create(['type' => NotificationType::MissingYou]);

    expect($notification->fresh()->type)->toBe('missing_you');
});

it('rejects an unknown notification type', function () {
    Notification::factory()->create(['type' => 'tidak_ada']);
})->throws(InvalidArgumentException::class, 'Jenis notifikasi tidak dikenal');

it('no longer restricts the type column at database level (string, not ENUM)', function () {
    $couple = Couple::factory()->create();

    // Menulis langsung ke DB (melewati model) membuktikan ENUM sudah hilang:
    // jenis baru cukup ditambah di NotificationType, tanpa migration.
    DB::table('notifications')->insert([
        'user_id' => $couple->user_one_id,
        'couple_id' => $couple->id,
        'type' => 'jenis_baru_nanti',
        'message' => 'x',
        'is_read' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(DB::table('notifications')->where('type', 'jenis_baru_nanti')->exists())->toBeTrue();
});
