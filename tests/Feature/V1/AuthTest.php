<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

/*
| /api/v1/auth: token untuk klien native, cookie sesi untuk PWA.
*/

$spa = ['Referer' => 'http://localhost/', 'Origin' => 'http://localhost'];

it('registers with a token when device_name is sent', function () {
    $response = $this->postJson('/api/v1/auth/register', [
        'name' => 'Telaga',
        'username' => 'telaga_m',
        'email' => 'telaga@example.test',
        'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123',
        'timezone' => 'Asia/Tokyo',
        'device_name' => 'android',
    ])->assertCreated();

    expect($response->json('data.token'))->toBeString()
        ->and($response->json('data.user.username'))->toBe('telaga_m')
        ->and($response->json('data.user.timezone'))->toBe('Asia/Tokyo')
        ->and($response->json('data.user'))->not->toHaveKey('password');
});

it('validates registration in indonesian', function () {
    $this->postJson('/api/v1/auth/register', ['username' => 'a b', 'password' => 'x'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Validasi gagal.')
        ->assertJsonPath('errors.name.0', 'nama wajib diisi.')
        ->assertJsonMissingPath('success');
});

it('logs in with username or email and returns a token', function (string $field) {
    $user = User::factory()->create(['password' => 'rahasia123']);

    $this->postJson('/api/v1/auth/login', [
        'login' => $user->{$field},
        'password' => 'rahasia123',
        'device_name' => 'iphone',
    ])->assertOk()->assertJsonPath('data.user.id', $user->id)->assertJsonStructure(['data' => ['token']]);
})->with(['username', 'email']);

it('rejects a wrong password with 422', function () {
    $user = User::factory()->create(['password' => 'rahasia123']);

    $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'salah', 'device_name' => 'x'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.login.0', 'Username/email atau password salah.');
});

it('logs the pwa in with a session cookie instead of a token', function () use ($spa) {
    $user = User::factory()->create(['password' => 'rahasia123']);

    $response = $this->withHeaders($spa)
        ->postJson('/api/v1/auth/login', ['login' => $user->username, 'password' => 'rahasia123'])
        ->assertOk()
        ->assertJsonMissingPath('data.token');

    $response->assertCookie(config('session.cookie'));
    $this->assertAuthenticatedAs($user, 'web');
    expect(PersonalAccessToken::count())->toBe(0);

    $this->withHeaders($spa)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.id', $user->id);
});

it('asks non-browser clients for a device_name', function () {
    $user = User::factory()->create(['password' => 'rahasia123']);

    $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'rahasia123'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('device_name');
});

it('throttles repeated login attempts', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $i) {
        $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'salah', 'device_name' => 'x'])
            ->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'salah', 'device_name' => 'x'])
        ->assertTooManyRequests()
        ->assertJsonPath('message', 'Terlalu banyak permintaan. Silakan coba lagi sebentar lagi.');
});

it('revokes the current token on logout', function () {
    $user = User::factory()->create();
    $token = $user->createToken('hp')->plainTextToken;

    $this->withToken($token)->postJson('/api/v1/auth/logout')->assertNoContent();

    expect($user->tokens()->count())->toBe(0);
});

it('requires authentication with a json 401', function () {
    $this->get('/api/v1/me')
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Silakan login terlebih dahulu.']);
});

it('sends a reset link pointing to the pwa without revealing unknown emails', function () {
    Notification::fake();
    $user = User::factory()->create();

    $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();
    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'tidak.ada@example.test'])
        ->assertOk()
        ->assertJsonPath('message', 'Jika email terdaftar, link reset password sudah dikirim.');

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
        $url = $notification->toMail($user)->actionUrl;

        return str_starts_with($url, config('app.frontend_url').'/reset-password?token=');
    });
});

it('resets the password and revokes existing tokens', function () {
    $user = User::factory()->create();
    $user->createToken('hp-lama');
    $token = Password::createToken($user);

    $this->postJson('/api/v1/auth/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'passwordbaru1',
        'password_confirmation' => 'passwordbaru1',
    ])->assertOk();

    expect($user->tokens()->count())->toBe(0);
    $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'passwordbaru1', 'device_name' => 'x'])
        ->assertOk();
});

it('rejects an invalid reset token', function () {
    $user = User::factory()->create();

    $this->postJson('/api/v1/auth/reset-password', [
        'token' => 'palsu',
        'email' => $user->email,
        'password' => 'passwordbaru1',
        'password_confirmation' => 'passwordbaru1',
    ])->assertUnprocessable()->assertJsonPath('errors.email.0', 'Link reset password tidak valid atau sudah kedaluwarsa.');
});

it('answers unknown v1 endpoints with json 404', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->get('/api/v1/tidak-ada')->assertNotFound()->assertJsonPath('message', 'Endpoint tidak ditemukan.');
});
