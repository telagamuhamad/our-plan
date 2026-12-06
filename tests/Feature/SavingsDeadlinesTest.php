<?php

use App\Models\Couple;
use App\Models\Saving;
use Laravel\Sanctum\Sanctum;

it('lists savings with upcoming deadlines', function () {
    $couple = Couple::factory()->create();
    $user = $couple->userOne;

    $upcoming = Saving::factory()->create(['user_id' => $user->id, 'target_date' => today()->addDays(3)->toDateString()]);
    Saving::factory()->create(['user_id' => $user->id, 'target_date' => today()->addDays(20)->toDateString()]);
    Saving::factory()->overdue()->create(['user_id' => $user->id]);
    Saving::factory()->completed()->create(['user_id' => $user->id]);
    Saving::factory()->shared()->create(['user_id' => $user->id, 'target_date' => today()->addDays(3)->toDateString()]);

    Sanctum::actingAs($user);

    $response = $this->getJson('/api/savings/upcoming-deadlines');

    $response->assertStatus(200)
        ->assertJsonStructure(['success', 'savings', 'count']);

    expect($response->json('count'))->toBe(1)
        ->and($response->json('savings.0.id'))->toBe($upcoming->id);
});

it('honours the days window on upcoming deadlines', function () {
    $couple = Couple::factory()->create();
    $user = $couple->userOne;

    Saving::factory()->create(['user_id' => $user->id, 'target_date' => today()->addDays(3)->toDateString()]);
    Saving::factory()->create(['user_id' => $user->id, 'target_date' => today()->addDays(20)->toDateString()]);

    Sanctum::actingAs($user);

    $response = $this->getJson('/api/savings/upcoming-deadlines?days=30');

    $response->assertStatus(200);

    expect($response->json('count'))->toBe(2);
});

it('returns an empty upcoming list when nothing qualifies', function () {
    $couple = Couple::factory()->create();
    $user = $couple->userOne;

    Saving::factory()->overdue()->create(['user_id' => $user->id]);

    Sanctum::actingAs($user);

    $response = $this->getJson('/api/savings/upcoming-deadlines');

    $response->assertStatus(200);

    expect($response->json('count'))->toBe(0);
});

it('lists overdue savings', function () {
    $couple = Couple::factory()->create();
    $user = $couple->userOne;

    Saving::factory()->overdue()->create(['user_id' => $user->id]);
    Saving::factory()->create(['user_id' => $user->id, 'target_date' => today()->addDays(3)->toDateString()]);
    Saving::factory()->completed()->create(['user_id' => $user->id, 'target_date' => today()->subDays(5)->toDateString()]);

    Sanctum::actingAs($user);

    $response = $this->getJson('/api/savings/overdue');

    $response->assertStatus(200)
        ->assertJsonStructure(['success', 'savings', 'count']);

    expect($response->json('count'))->toBe(1);
});
