<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

/**
 * Membuat pasangan kunci VAPID untuk Web Push. Dijalankan sekali per server;
 * mengganti kunci membuat semua langganan push lama tidak berlaku.
 */
class GenerateVapidKeys extends Command
{
    protected $signature = 'push:vapid';

    protected $description = 'Buat pasangan kunci VAPID (Web Push) untuk ditaruh di .env';

    public function handle(): int
    {
        if (filled(config('services.webpush.public_key'))) {
            $this->warn('VAPID_PUBLIC_KEY sudah terisi. Mengganti kunci membuat semua HP harus mengaktifkan notifikasi ulang.');
        }

        $keys = VAPID::createVapidKeys();

        $this->line('Tambahkan ke .env (private key jangan dibagikan):');
        $this->newLine();
        $this->line('VAPID_PUBLIC_KEY='.$keys['publicKey']);
        $this->line('VAPID_PRIVATE_KEY='.$keys['privateKey']);
        $this->line('VAPID_SUBJECT='.(str_starts_with((string) config('app.url'), 'https://') ? config('app.url') : 'https://domain-kamu.example'));

        return self::SUCCESS;
    }
}
