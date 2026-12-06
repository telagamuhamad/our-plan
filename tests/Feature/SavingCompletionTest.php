<?php

use App\Models\Couple;
use App\Models\Notification;
use App\Models\Saving;
use Laravel\Sanctum\Sanctum;

it('marks a saving as completed and notifies the partner', function () {
    $couple = Couple::factory()->create();
    $user = $couple->userOne;
    $saving = Saving::factory()->create(['user_id' => $user->id]);

    Sanctum::actingAs($user);

    $response = $this->postJson("/api/savings/{$saving->id}/mark-completed");

    $response->assertStatus(200)
        ->assertJsonStructure(['success', 'message', 'saving']);

    expect($saving->fresh()->completed_at)->not->toBeNull()
        ->and(
            Notification::where('user_id', $couple->user_two_id)
                ->where('type', 'saving_milestone_100')
                ->exists()
        )->toBeTrue();
});

it('is idempotent when marking a saving as completed twice', function () {
    $couple = Couple::factory()->create();
    $user = $couple->userOne;
    $saving = Saving::factory()->create(['user_id' => $user->id]);

    Sanctum::actingAs($user);

    $this->postJson("/api/savings/{$saving->id}/mark-completed")->assertStatus(200);
    $this->postJson("/api/savings/{$saving->id}/mark-completed")->assertStatus(200);

    expect(
        Notification::where('user_id', $couple->user_two_id)
            ->where('type', 'saving_milestone_100')
            ->count()
    )->toBe(1);
});
