<?php

use App\Models\Couple;
use App\Models\CoupleTask;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('lists tasks for the authenticated couple', function () {
    $couple = Couple::factory()->create();
    $user = $couple->userOne;

    CoupleTask::factory()->count(2)->create(['couple_id' => $couple->id]);

    Sanctum::actingAs($user);

    $response = $this->getJson('/api/tasks');

    $response->assertStatus(200)
        ->assertJsonStructure(['data' => [['id', 'title', 'assigned_to']]]);

    expect($response->json('data'))->toHaveCount(2);
});

it('filters tasks by assignee', function () {
    $couple = Couple::factory()->create();
    $user = $couple->userOne;

    CoupleTask::factory()->create(['couple_id' => $couple->id, 'assigned_to' => 'user_one']);
    CoupleTask::factory()->create(['couple_id' => $couple->id, 'assigned_to' => 'user_two']);
    CoupleTask::factory()->create(['couple_id' => $couple->id, 'assigned_to' => 'both']);

    Sanctum::actingAs($user);

    $response = $this->getJson('/api/tasks?assigned_to=user_one');

    $response->assertStatus(200);

    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0.assigned_to'))->toBe('user_one');
});

it('rejects the task listing for a user without a couple', function () {
    $user = User::factory()->create();

    Sanctum::actingAs($user);

    $this->getJson('/api/tasks')
        ->assertStatus(403)
        ->assertJson(['message' => 'Anda harus terhubung dengan pasangan terlebih dahulu.']);
});
