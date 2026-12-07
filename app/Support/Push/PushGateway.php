<?php

namespace App\Support\Push;

use App\Models\PushSubscription;

/**
 * Pengirim push ke satu langganan. Diganti versi palsu di test.
 */
interface PushGateway
{
    public function send(PushSubscription $subscription, string $payload): PushDelivery;
}
