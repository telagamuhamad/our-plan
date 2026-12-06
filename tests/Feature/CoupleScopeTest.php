<?php

use App\Models\Couple;
use App\Models\Meeting;
use App\Models\Saving;
use App\Models\SavingTransaction;
use App\Models\Travel;
use App\Models\User;
use Illuminate\Database\QueryException;
use Laravel\Sanctum\Sanctum;

/*
| Perilaku dasar BelongsToCouple / CoupleScope (Fase 1).
*/

it('fills couple_id from the logged in user when creating via the api', function () {
    $couple = Couple::factory()->create();
    Sanctum::actingAs($couple->userTwo);

    $this->postJson('/api/meetings/store', [
        'location' => 'Yogyakarta',
        'start_date' => today()->addDays(4)->toDateString(),
        'end_date' => today()->addDays(6)->toDateString(),
    ])->assertOk();

    expect(Meeting::where('location', 'Yogyakarta')->value('couple_id'))->toBe($couple->id);
});

it('fills couple_id from the owner when there is no logged in user', function () {
    $couple = Couple::factory()->create();

    $meeting = Meeting::factory()->create(['travelling_user_id' => $couple->user_one_id]);
    $travel = Travel::factory()->create(['meeting_id' => $meeting->id]);
    $saving = Saving::factory()->create(['user_id' => $couple->user_two_id]);
    $transaction = SavingTransaction::factory()->create(['saving_id' => $saving->id]);

    expect([$meeting->couple_id, $travel->couple_id, $saving->couple_id, $transaction->couple_id])
        ->each->toBe($couple->id);
});

it('refuses to store couple data without a resolvable couple', function () {
    $loner = User::factory()->create();

    Saving::factory()->create(['user_id' => $loner->id]);
})->throws(QueryException::class);

it('does not scope queries without a logged in user (console, queue)', function () {
    Meeting::factory()->count(2)->create();

    expect(Meeting::count())->toBe(2);
});

it('shows no couple data to a logged in user without a couple', function () {
    Meeting::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    expect(Meeting::count())->toBe(0);
});

it('never stores data into another couple via a client supplied couple_id', function () {
    $mine = Couple::factory()->create();
    $other = Couple::factory()->create();
    Sanctum::actingAs($mine->userOne);

    $payload = [
        'location' => 'Malang',
        'start_date' => today()->addDays(4)->toDateString(),
        'end_date' => today()->addDays(6)->toDateString(),
    ];

    // couple_id couple lain ditolak oleh middleware belongs.to.couple.
    $this->postJson('/api/meetings/store', $payload + ['couple_id' => $other->id])->assertForbidden();

    // couple_id milik sendiri boleh, dan data tetap masuk ke couple sendiri.
    $this->postJson('/api/meetings/store', $payload + ['couple_id' => $mine->id])->assertOk();

    auth()->forgetGuards();

    expect(Meeting::where('location', 'Malang')->pluck('couple_id')->all())->toBe([$mine->id]);
});

it('protects the legacy web routes too', function () {
    $foreign = Meeting::factory()->create();
    $me = Couple::factory()->create()->userOne;

    $this->actingAs($me)->get("/meetings/show/{$foreign->id}")->assertNotFound();
});
