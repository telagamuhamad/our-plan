<?php

use App\Models\Couple;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

it('shows my own profile including email', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.email', $user->email)
        ->assertJsonPath('data.has_couple', false);
});

it('updates only the fields that are sent', function () {
    $user = User::factory()->create(['name' => 'Lama', 'timezone' => 'Asia/Jakarta']);
    Sanctum::actingAs($user);

    $this->patchJson('/api/v1/me', ['timezone' => 'Asia/Tokyo'])
        ->assertOk()
        ->assertJsonPath('data.timezone', 'Asia/Tokyo')
        ->assertJsonPath('data.name', 'Lama');

    $this->patchJson('/api/v1/me', ['timezone' => 'Mars/Olympus'])->assertJsonValidationErrors('timezone');
});

it('edits name, username and email from the profile sheet', function () {
    $user = User::factory()->create(['name' => 'Lama', 'username' => 'lama']);
    Sanctum::actingAs($user);

    $this->patchJson('/api/v1/me', ['name' => 'Ayu Baru', 'username' => 'ayu_baru', 'email' => 'ayu.baru@example.test'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Ayu Baru')
        ->assertJsonPath('data.username', 'ayu_baru')
        ->assertJsonPath('data.email', 'ayu.baru@example.test');

    $this->patchJson('/api/v1/me', ['name' => '', 'username' => 'ada spasi'])
        ->assertJsonValidationErrors(['name', 'username']);

    expect($user->fresh()->name)->toBe('Ayu Baru');
});

it('does not allow taking another username', function () {
    $other = User::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->patchJson('/api/v1/me', ['username' => $other->username])->assertJsonValidationErrors('username');
});

it('changes the password only with the current password', function () {
    $user = User::factory()->create(['password' => 'rahasia123']);
    $user->createToken('hp-lain');
    Sanctum::actingAs($user);

    $this->putJson('/api/v1/me/password', [
        'current_password' => 'salah',
        'password' => 'passwordbaru1',
        'password_confirmation' => 'passwordbaru1',
    ])->assertJsonPath('errors.current_password.0', 'Password saat ini salah.');

    $this->putJson('/api/v1/me/password', [
        'current_password' => 'rahasia123',
        'password' => 'passwordbaru1',
        'password_confirmation' => 'passwordbaru1',
    ])->assertOk();

    expect(Hash::check('passwordbaru1', $user->fresh()->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(0);
});

it('uploads and removes the avatar on the private disk', function () {
    Storage::fake('media');
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $url = $this->post('/api/v1/me/avatar', ['avatar' => UploadedFile::fake()->image('me.jpg', 1000, 1000)])
        ->assertOk()
        ->json('data.avatar_url');

    expect($url)->toContain('/media/avatars/')->toContain('signature=');
    Storage::disk('media')->assertExists($user->fresh()->avatar_path);

    $this->deleteJson('/api/v1/me/avatar')->assertOk()->assertJsonPath('data.avatar_url', null);
    expect(Storage::disk('media')->allFiles())->toBe([]);
});

it('hides the partner email', function () {
    $couple = Couple::factory()->create();
    Sanctum::actingAs($couple->userOne);

    $this->getJson('/api/v1/couple')
        ->assertOk()
        ->assertJsonPath('data.partner.id', $couple->user_two_id)
        ->assertJsonMissingPath('data.partner.email');
});
