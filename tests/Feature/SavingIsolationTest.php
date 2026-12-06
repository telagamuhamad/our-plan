<?php

use App\Models\Couple;
use App\Models\Notification;
use App\Models\Saving;
use Laravel\Sanctum\Sanctum;

/*
| Tabungan couple lain tidak boleh terlihat atau diubah. Tabungan milik
| pasangan dan tabungan bersama (user_id NULL) tetap terlihat.
*/

beforeEach(function () {
    $this->couple = Couple::factory()->create();
    $this->user = $this->couple->userOne;
    $this->partner = $this->couple->userTwo;
    $this->otherCouple = Couple::factory()->create();
    $this->stranger = $this->otherCouple->userOne;
});

it('only lists upcoming deadlines of the couple and shared savings', function () {
    $soon = today()->addDays(3)->toDateString();

    $mine = Saving::factory()->create(['user_id' => $this->user->id, 'target_date' => $soon]);
    $partners = Saving::factory()->create(['user_id' => $this->partner->id, 'target_date' => $soon]);
    // Tabungan bersama (tanpa user_id) tetap milik couple lewat couple_id.
    $ownerless = Saving::factory()->create(['user_id' => null, 'couple_id' => $this->couple->id, 'target_date' => $soon]);
    Saving::factory()->create(['user_id' => $this->stranger->id, 'target_date' => $soon]);

    Sanctum::actingAs($this->user);

    $ids = collect($this->getJson('/api/savings/upcoming-deadlines')->assertOk()->json('savings'))
        ->pluck('id')->sort()->values()->all();

    expect($ids)->toBe(collect([$mine->id, $partners->id, $ownerless->id])->sort()->values()->all());
});

it('only lists overdue savings of the couple', function () {
    $mine = Saving::factory()->overdue()->create(['user_id' => $this->user->id]);
    Saving::factory()->overdue()->create(['user_id' => $this->stranger->id]);

    Sanctum::actingAs($this->user);

    $response = $this->getJson('/api/savings/overdue')->assertOk();

    expect($response->json('count'))->toBe(1)
        ->and($response->json('savings.0.id'))->toBe($mine->id);
});

it('returns 404 when marking another couple\'s saving as completed', function () {
    $foreign = Saving::factory()->create(['user_id' => $this->stranger->id]);

    Sanctum::actingAs($this->user);

    $this->postJson("/api/savings/{$foreign->id}/mark-completed")->assertNotFound();

    expect($foreign->fresh()->completed_at)->toBeNull()
        ->and(Notification::where('type', 'saving_milestone_100')->exists())->toBeFalse();
});

it('allows marking the partner\'s saving as completed', function () {
    $partners = Saving::factory()->create(['user_id' => $this->partner->id]);

    Sanctum::actingAs($this->user);

    $this->postJson("/api/savings/{$partners->id}/mark-completed")->assertOk();

    expect($partners->fresh()->completed_at)->not->toBeNull();
});
