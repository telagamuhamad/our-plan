<?php

namespace App\Models;

use App\Enums\NotificationType;
use App\Models\Concerns\BelongsToCouple;
use App\Services\PushService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class Notification extends Model
{
    use BelongsToCouple, HasFactory;

    protected $fillable = [
        'user_id',
        'couple_id',
        'type',
        'post_id',
        'actor_id',
        'message',
        'link',
        'is_read',
        'read_at',
    ];

    protected $casts = [
        'is_read' => 'boolean',
        'read_at' => 'datetime',
    ];

    /**
     * Kolom type berupa string biasa (bukan ENUM DB lagi), jadi jenisnya
     * divalidasi di sini terhadap App\Enums\NotificationType. Atribut tetap
     * string (tanpa enum cast) supaya kode lama yang membandingkan
     * `$notification->type === 'reaction'` tetap jalan.
     */
    protected static function booted(): void
    {
        static::saving(function (Notification $notification) {
            if ($notification->type instanceof NotificationType) {
                $notification->type = $notification->type->value;
            }

            if (NotificationType::tryFrom((string) $notification->type) === null) {
                throw new InvalidArgumentException(
                    "Jenis notifikasi tidak dikenal: '{$notification->type}'. Tambahkan dulu ke App\\Enums\\NotificationType."
                );
            }
        });

        // Setiap notifikasi baru (dari v1 maupun Blade lama) juga dikirim sebagai Web Push.
        static::created(fn (Notification $notification) => app(PushService::class)->notify($notification));
    }

    /**
     * Kabari pasangan si pelaku (notifikasi di app + push). Null bila belum berpasangan.
     *
     * @param  array<string, mixed>  $params  pengganti untuk teks lang `api.activity.{key}`; :name otomatis
     */
    public static function toPartnerOf(User $actor, NotificationType $type, string $key, array $params = [], string $link = '/', ?int $postId = null): ?self
    {
        $partner = $actor->partner();

        if ($partner === null) {
            return null;
        }

        return self::create([
            'user_id' => $partner->id,
            'couple_id' => $actor->couple_id,
            'type' => $type,
            'actor_id' => $actor->id,
            'post_id' => $postId,
            'message' => __("api.activity.{$key}", ['name' => $actor->name, ...$params]),
            'link' => $link,
        ]);
    }

    public function typeEnum(): NotificationType
    {
        return NotificationType::from($this->type);
    }

    /**
     * The user who receives the notification.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The couple associated with the notification.
     */
    public function couple()
    {
        return $this->belongsTo(Couple::class);
    }

    /**
     * The post associated with the notification.
     */
    public function post()
    {
        return $this->belongsTo(TimelinePost::class, 'post_id');
    }

    /**
     * The user who triggered the notification.
     */
    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * Mark as read.
     */
    public function markAsRead(): bool
    {
        $this->is_read = true;
        $this->read_at = now();

        return $this->save();
    }

    /**
     * Mark as unread.
     */
    public function markAsUnread(): bool
    {
        $this->is_read = false;
        $this->read_at = null;

        return $this->save();
    }

    /**
     * Scope for unread notifications.
     */
    public function scopeUnread($query)
    {
        return $query->where('is_read', false);
    }

    /**
     * Scope for read notifications.
     */
    public function scopeRead($query)
    {
        return $query->where('is_read', true);
    }

    /**
     * couple_id saat dibuat dari console/seeder (tanpa user login).
     */
    public function resolveCoupleIdFromOwner(): ?int
    {
        return static::coupleIdOf(User::class, $this->user_id);
    }
}
