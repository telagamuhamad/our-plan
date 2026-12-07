<?php

namespace App\Services;

use App\Jobs\SendPushNotification;
use App\Models\Notification;
use App\Models\PushSubscription;
use App\Models\User;
use App\Support\Push\NotificationPush;
use App\Support\Push\PushDelivery;
use App\Support\Push\PushGateway;
use App\Support\Push\PushMessage;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Web Push (REVAMP_PLAN 4.4): setiap notifikasi yang tersimpan juga dikirim
 * sebagai push lewat queue. Saat jam tenang atau status "Tidur" penerima,
 * push ditunda sampai selesai; notifikasinya tetap langsung ada di app.
 */
class PushService
{
    public function __construct(private PushGateway $gateway) {}

    public function isConfigured(): bool
    {
        return filled(config('services.webpush.public_key')) && filled(config('services.webpush.private_key'));
    }

    /**
     * Dipanggil saat baris notifikasi baru dibuat (lihat Notification::booted).
     */
    public function notify(Notification $notification): void
    {
        $message = NotificationPush::message($notification);
        $recipient = $notification->user;

        if ($message !== null && $recipient !== null) {
            $this->toUser($recipient, $message);
        }
    }

    /**
     * Antrekan push untuk semua HP/browser user. `$respectQuiet = false` hanya
     * untuk push yang diminta user sendiri (tes notifikasi).
     */
    public function toUser(User $user, PushMessage $message, bool $respectQuiet = true): void
    {
        if (! $this->isConfigured() || ! $user->pushSubscriptions()->exists()) {
            return;
        }

        $until = $respectQuiet ? $this->quietUntil($user) : null;

        // Queue "sync" (dev/test) tidak bisa menunda: push saat jam tenang dilewati saja.
        if ($until !== null && config('queue.default') === 'sync') {
            return;
        }

        SendPushNotification::dispatch($user->id, $message, $respectQuiet)->afterCommit()->delay($until);
    }

    /**
     * Akhir jam tenang/status Tidur yang sedang berlaku, atau null bila boleh kirim sekarang.
     */
    public function quietUntil(User $user, ?CarbonImmutable $from = null): ?CarbonImmutable
    {
        $now = $from ?? CarbonImmutable::now();
        $at = $now;
        $sleep = $user->activeStatus();

        // Status Tidur dan jam tenang bisa bersambung, jadi cek beberapa kali.
        for ($i = 0; $i < 3; $i++) {
            $moved = false;

            if ($sleep?->status === 'sleep' && $sleep->expires_at->greaterThan($at)) {
                $at = $sleep->expires_at->toImmutable();
                $moved = true;
            }

            if (($end = $user->quietHoursEndAfter($at)) !== null) {
                $at = $end;
                $moved = true;
            }

            if (! $moved) {
                break;
            }
        }

        return $at->greaterThan($now) ? $at : null;
    }

    /**
     * Kirim sekarang ke semua langganan user (dipanggil dari job).
     *
     * @return int jumlah langganan yang berhasil menerima
     */
    public function deliver(User $user, PushMessage $message): int
    {
        $badge = Notification::where('user_id', $user->id)->where('is_read', false)->count();
        $payload = $message->payload($badge);
        $sent = 0;

        foreach ($user->pushSubscriptions()->get() as $subscription) {
            try {
                $result = $this->gateway->send($subscription, $payload);
            } catch (Throwable $e) {
                // Push hanya pelengkap: jangan sampai menggagalkan request/job lain.
                report($e);
                $result = PushDelivery::Failed;
            }

            if ($result === PushDelivery::Sent) {
                $subscription->forceFill(['last_used_at' => now()])->save();
                $sent++;
            } elseif ($result === PushDelivery::Expired) {
                $subscription->delete();
            }
        }

        return $sent;
    }

    /**
     * Simpan (atau perbarui) langganan browser ini untuk user. Endpoint yang
     * sebelumnya milik user lain (HP dipakai bergantian) dipindah ke user ini.
     *
     * @param  array{endpoint: string, keys: array{p256dh: string, auth: string}, content_encoding?: string|null}  $data
     */
    public function subscribe(User $user, array $data, ?string $userAgent): PushSubscription
    {
        return PushSubscription::updateOrCreate(
            ['endpoint_hash' => PushSubscription::hashEndpoint($data['endpoint'])],
            [
                'user_id' => $user->id,
                'endpoint' => $data['endpoint'],
                'public_key' => $data['keys']['p256dh'],
                'auth_token' => $data['keys']['auth'],
                'content_encoding' => $data['content_encoding'] ?? 'aes128gcm',
                'user_agent' => $userAgent ? mb_substr($userAgent, 0, 255) : null,
            ],
        );
    }
}
