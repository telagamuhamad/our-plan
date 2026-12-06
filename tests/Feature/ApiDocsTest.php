<?php

use App\Models\User;
use Illuminate\Support\Facades\Gate;

it('keeps the api docs closed outside the local environment', function () {
    $this->get('/docs/api')->assertForbidden();
    $this->get('/docs/api.json')->assertForbidden();
});

it('generates the openapi document for the api routes', function () {
    Gate::define('viewApiDocs', fn (?User $user = null) => true);

    $response = $this->getJson('/docs/api.json')->assertOk();

    expect($response->json('info.title'))->not->toBeEmpty()
        ->and($response->json('paths'))->toHaveKeys(['/login', '/tasks', '/savings/upcoming-deadlines'])
        ->and($response->json('components.securitySchemes'))->not->toBeEmpty();
});

it('renders the api docs ui when allowed', function () {
    Gate::define('viewApiDocs', fn (?User $user = null) => true);

    $this->get('/docs/api')->assertOk()->assertSee('Our Plan API');
});
