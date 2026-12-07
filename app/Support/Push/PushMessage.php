<?php

namespace App\Support\Push;

/**
 * Isi satu push. `path` adalah rute PWA (tanpa awalan /app), dibuka saat
 * notifikasi diketuk. `tag` membuat push sejenis saling menggantikan.
 */
final readonly class PushMessage
{
    public function __construct(
        public string $title,
        public string $body,
        public string $path = '/',
        public ?string $tag = null,
        public ?int $notificationId = null,
    ) {}

    /**
     * JSON yang dibaca service worker (public/sw-push.js).
     */
    public function payload(?int $badge = null): string
    {
        return json_encode(array_filter([
            'title' => $this->title,
            'body' => $this->body,
            'url' => '/app'.($this->path === '/' ? '/' : $this->path),
            'tag' => $this->tag,
            'notification_id' => $this->notificationId,
            'badge' => $badge,
        ], fn ($value) => $value !== null), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
