<?php

use App\Services\QuestionGeneratorService;
use Tests\TestCase;

uses(TestCase::class);

it('is not configured, instead of crashing, when the provider has no API key', function (string $provider) {
    config([
        'services.question_generator.provider' => $provider,
        "services.question_generator.{$provider}_api_key" => null,
    ]);

    $service = new QuestionGeneratorService;

    expect($service->isConfigured())->toBeFalse()
        ->and($service->generateDailyQuestion()['question'])->toBeString()->not->toBeEmpty();
})->with(['groq', 'zai', 'gemini', 'openai']);

it('reads the API key from config only', function () {
    config(['services.question_generator.provider' => 'gemini', 'services.question_generator.gemini_api_key' => 'test-key']);

    expect((new QuestionGeneratorService)->isConfigured())->toBeTrue();
});
