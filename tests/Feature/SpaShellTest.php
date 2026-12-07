<?php

/*
| PWA React dilayani satu shell Blade di /app; routing dilakukan di klien.
*/

beforeEach(fn () => $this->withoutVite());

it('serves the PWA shell for every client route under /app', function (string $path) {
    $this->get($path)
        ->assertOk()
        ->assertSee('<div id="app"></div>', false)
        ->assertSee('rel="manifest" href="/manifest.webmanifest"', false)
        ->assertSee('viewport-fit=cover', false);
})->with(['/app', '/app/', '/app/login', '/app/pairing', '/app/us/anything/deep']);

it('serves the shell without a session (the client decides what to show)', function () {
    $this->get('/app/reset-password?token=abc&email=a%40example.test')->assertOk();
});

it('redirects old web addresses to the PWA', function () {
    $this->get('/')->assertRedirect('/app');
    $this->get('/login')->assertRedirect('/app/login');
    $this->get('/meetings/index')->assertRedirect('/app');
});

it('points password reset links at the PWA', function () {
    expect(config('app.frontend_url'))->toBe(rtrim(config('app.url'), '/').'/app');
});

it('ships a manifest scoped to the PWA', function () {
    $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

    expect($manifest)
        ->toMatchArray(['start_url' => '/app/', 'scope' => '/app/', 'display' => 'standalone'])
        ->and(collect($manifest['icons'])->pluck('purpose')->filter()->values()->all())->toContain('maskable');

    foreach ($manifest['icons'] as $icon) {
        expect(public_path(ltrim($icon['src'], '/')))->toBeFile();
    }
});
