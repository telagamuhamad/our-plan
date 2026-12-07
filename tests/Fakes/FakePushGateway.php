<?php

namespace Tests\Fakes;

use App\Models\PushSubscription;
use App\Support\Push\PushDelivery;
use App\Support\Push\PushGateway;

/**
 * Pengganti WebPushGateway di test: mencatat push, tanpa jaringan.
 */
class FakePushGateway implements PushGateway
{
    /** @var list<array{subscription_id: int, user_id: int, payload: array<string, mixed>}> */
    public array $sent = [];

    /** @var array<string, PushDelivery> endpoint → hasil yang dipaksakan */
    public array $results = [];

    public function send(PushSubscription $subscription, string $payload): PushDelivery
    {
        $result = $this->results[$subscription->endpoint] ?? PushDelivery::Sent;

        if ($result === PushDelivery::Sent) {
            $this->sent[] = [
                'subscription_id' => $subscription->id,
                'user_id' => $subscription->user_id,
                'payload' => json_decode($payload, true, flags: JSON_THROW_ON_ERROR),
            ];
        }

        return $result;
    }

    /** @return list<array<string, mixed>> */
    public function payloadsFor(int $userId): array
    {
        return array_values(array_map(
            fn (array $push) => $push['payload'],
            array_filter($this->sent, fn (array $push) => $push['user_id'] === $userId),
        ));
    }
}
