<?php

namespace App\Support\Push;

use App\Models\PushSubscription;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/**
 * Web Push standar (VAPID + payload terenkripsi) lewat minishlink/web-push.
 */
class WebPushGateway implements PushGateway
{
    private ?WebPush $client = null;

    /**
     * @param  array{public_key: ?string, private_key: ?string, subject: ?string}  $config
     */
    public function __construct(private array $config) {}

    public function send(PushSubscription $subscription, string $payload): PushDelivery
    {
        $report = $this->client()->sendOneNotification(
            new Subscription(
                $subscription->endpoint,
                $subscription->public_key,
                $subscription->auth_token,
                $subscription->content_encoding ?: 'aes128gcm',
            ),
            $payload,
            // Simpan maksimal 1 hari bila HP sedang mati; urgensi normal (bukan alarm).
            ['TTL' => 86400, 'urgency' => 'normal'],
        );

        if ($report->isSuccess()) {
            return PushDelivery::Sent;
        }

        if ($report->isSubscriptionExpired()) {
            return PushDelivery::Expired;
        }

        Log::warning('Web Push gagal', [
            'subscription_id' => $subscription->id,
            'status' => $report->getResponse()?->getStatusCode(),
            'reason' => $report->getReason(),
        ]);

        return PushDelivery::Failed;
    }

    private function client(): WebPush
    {
        return $this->client ??= new WebPush(['VAPID' => [
            'subject' => $this->config['subject'],
            'publicKey' => $this->config['public_key'],
            'privateKey' => $this->config['private_key'],
        ]]);
    }
}
