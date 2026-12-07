<?php

namespace App\Jobs;

use App\Models\Notification;
use App\Models\User;
use App\Services\PushService;
use App\Support\Push\PushMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendPushNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(
        public int $userId,
        public PushMessage $message,
        public bool $respectQuiet = true,
    ) {}

    public function handle(PushService $push): void
    {
        $user = User::find($this->userId);

        if ($user === null) {
            return;
        }

        // Sudah dibaca di app selama push tertunda: tidak perlu membunyikan HP lagi.
        if ($this->message->notificationId !== null
            && ! Notification::whereKey($this->message->notificationId)->where('is_read', false)->exists()) {
            return;
        }

        // Jam tenang/status Tidur bisa berubah setelah push diantrekan: antrekan ulang
        // (job baru, bukan release(), supaya penundaan tidak menghabiskan jatah percobaan).
        if ($this->respectQuiet && ($until = $push->quietUntil($user)) !== null) {
            // Queue "sync" mengabaikan delay; tanpa penjagaan ini job akan berputar terus.
            if ($this->job?->getConnectionName() !== 'sync') {
                self::dispatch($this->userId, $this->message, $this->respectQuiet)->delay($until);
            }

            return;
        }

        $push->deliver($user, $this->message);
    }
}
