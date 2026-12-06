<?php

use App\Models\Couple;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('returns null when not paired yet', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/couple')->assertOk()->assertExactJson(['data' => null]);
});

it('pairs two users: invite, join, confirm twice', function () {
    $aku = User::factory()->create();
    $dia = User::factory()->create();

    Sanctum::actingAs($aku);
    $code = $this->postJson('/api/v1/couple/invite')
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->json('data.invite_code');
    expect($code)->toMatch('/^[A-Z2-9]{6}$/');

    // Fitur belum bisa dipakai selama pending.
    $this->getJson('/api/v1/home')->assertForbidden();

    Sanctum::actingAs($dia);
    $this->postJson('/api/v1/couple/join', ['invite_code' => strtolower($code)])
        ->assertOk()
        ->assertJsonPath('data.partner.id', $aku->id);
    $this->postJson('/api/v1/couple/confirm')->assertOk()->assertJsonPath('data.confirmed_by_me', true);
    $this->postJson('/api/v1/couple/confirm')->assertStatus(409);

    Sanctum::actingAs($aku->fresh());
    $this->postJson('/api/v1/couple/confirm')
        ->assertOk()
        ->assertJsonPath('data.status', 'active')
        ->assertJsonMissingPath('data.invite_code');

    $this->getJson('/api/v1/home')->assertOk();
});

it('cannot confirm before the partner joins', function () {
    $aku = User::factory()->create();
    Sanctum::actingAs($aku);
    $this->postJson('/api/v1/couple/invite')->assertCreated();

    $this->postJson('/api/v1/couple/confirm')
        ->assertStatus(409)
        ->assertJsonPath('message', 'Pasanganmu belum bergabung memakai kode undangan.');
});

it('rejects invalid, own, and used invite codes', function () {
    $aku = User::factory()->create();
    Sanctum::actingAs($aku);
    $code = $this->postJson('/api/v1/couple/invite')->json('data.invite_code');

    $this->postJson('/api/v1/couple/join', ['invite_code' => $code])->assertStatus(409);

    $orangLain = User::factory()->create();
    Sanctum::actingAs($orangLain);
    $this->postJson('/api/v1/couple/join', ['invite_code' => 'ZZZZZZ'])
        ->assertJsonPath('errors.invite_code.0', 'Kode undangan tidak valid.');

    $couple = Couple::factory()->create();
    Sanctum::actingAs(User::factory()->create());
    $this->postJson('/api/v1/couple/join', ['invite_code' => $couple->invite_code])->assertStatus(409);
});

it('updates name and together_since and counts the days in my timezone', function () {
    $couple = Couple::factory()->create();
    $this->travelTo('2026-12-06 20:00:00'); // UTC: sudah 7 Des di Tokyo
    $couple->userOne->update(['timezone' => 'Asia/Tokyo']);
    Sanctum::actingAs($couple->userOne->fresh());

    $this->patchJson('/api/v1/couple', ['name' => 'Kita', 'together_since' => '2026-12-01'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Kita')
        ->assertJsonPath('data.together_since', '2026-12-01')
        ->assertJsonPath('data.days_together', 7);

    $this->patchJson('/api/v1/couple', ['together_since' => '2099-01-01'])->assertJsonValidationErrors('together_since');

    // "Hari ini" menurut zona user: 7 Des sudah boleh di Tokyo walau di UTC masih 6 Des, 8 Des belum.
    $this->patchJson('/api/v1/couple', ['together_since' => '2026-12-07'])->assertOk()->assertJsonPath('data.days_together', 1);
    $this->patchJson('/api/v1/couple', ['together_since' => '2026-12-08'])->assertJsonValidationErrors('together_since');
});

it('unpairs both users', function () {
    $couple = Couple::factory()->create();
    Sanctum::actingAs($couple->userOne);

    $this->deleteJson('/api/v1/couple')->assertNoContent();

    expect($couple->userOne->fresh()->couple_id)->toBeNull()
        ->and($couple->userTwo->fresh()->couple_id)->toBeNull()
        ->and(Couple::find($couple->id))->toBeNull();
});
