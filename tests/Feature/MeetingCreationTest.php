<?php

use App\Models\Couple;
use App\Models\Meeting;
use Laravel\Sanctum\Sanctum;

it('creates a meeting when preparation booleans are omitted', function () {
    $couple = Couple::factory()->create();
    $user = $couple->userOne;

    Sanctum::actingAs($user);

    $response = $this->postJson('/api/meetings/store', [
        'location' => 'Bandung',
        'start_date' => today()->addDays(10)->toDateString(),
        'end_date' => today()->addDays(13)->toDateString(),
        'note' => 'Ketemuan akhir tahun',
    ]);

    $response->assertStatus(200)
        ->assertJsonStructure(['success', 'message', 'data']);

    $meeting = Meeting::latest('id')->first();

    expect($meeting)->not->toBeNull()
        ->and((bool) $meeting->is_departure_transport_ready)->toBeFalse()
        ->and((bool) $meeting->is_return_transport_ready)->toBeFalse()
        ->and((bool) $meeting->is_rest_place_ready)->toBeFalse()
        ->and($meeting->location)->toBe('Bandung');
});

it('stores explicit boolean values as sent', function () {
    $couple = Couple::factory()->create();
    $user = $couple->userOne;

    Sanctum::actingAs($user);

    $response = $this->postJson('/api/meetings/store', [
        'location' => 'Bandung',
        'start_date' => today()->addDays(10)->toDateString(),
        'end_date' => today()->addDays(13)->toDateString(),
        'is_departure_transport_ready' => true,
        'is_return_transport_ready' => false,
        'is_rest_place_ready' => true,
    ]);

    $response->assertStatus(200);

    $meeting = Meeting::latest('id')->first();

    expect((bool) $meeting->is_departure_transport_ready)->toBeTrue()
        ->and((bool) $meeting->is_return_transport_ready)->toBeFalse()
        ->and((bool) $meeting->is_rest_place_ready)->toBeTrue();
});

it('rejects a meeting without dates with indonesian validation messages', function () {
    $couple = Couple::factory()->create();
    $user = $couple->userOne;

    Sanctum::actingAs($user);

    $response = $this->postJson('/api/meetings/store', [
        'location' => 'Bandung',
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['start_date', 'end_date']);

    expect($response->json('errors.start_date.0'))->toBe('Tanggal awal pertemuan wajib diisi.')
        ->and($response->json('errors.end_date.0'))->toBe('Tanggal akhir pertemuan wajib diisi.');
});

it('updates a meeting without resending preparation booleans', function () {
    $couple = Couple::factory()->create();
    $user = $couple->userOne;
    $meeting = Meeting::factory()->create(['travelling_user_id' => $user->id]);

    Sanctum::actingAs($user);

    $response = $this->putJson("/api/meetings/update/{$meeting->id}", [
        'location' => 'Jakarta',
        'start_date' => today()->addDays(15)->toDateString(),
        'end_date' => today()->addDays(17)->toDateString(),
    ]);

    $response->assertStatus(200);

    expect($meeting->fresh()->location)->toBe('Jakarta')
        ->and((bool) $meeting->fresh()->is_departure_transport_ready)->toBeFalse();
});
