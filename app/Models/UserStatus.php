<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Status kesibukan singkat (REVAMP_PLAN 3.3 #1). Satu baris per user, ditimpa
 * setiap kali status diganti, dan dianggap tidak ada setelah `expires_at`.
 */
class UserStatus extends Model
{
    /** Status → emoji, label, dan lama default (menit). */
    public const STATUSES = [
        'work' => ['emoji' => '💼', 'label' => 'Kerja', 'minutes' => 8 * 60],
        'commute' => ['emoji' => '🚗', 'label' => 'Di jalan', 'minutes' => 60],
        'sleep' => ['emoji' => '😴', 'label' => 'Tidur', 'minutes' => 8 * 60],
        'free' => ['emoji' => '📞', 'label' => 'Free, telepon yuk', 'minutes' => 60],
        'missing' => ['emoji' => '🥺', 'label' => 'Lagi kangen', 'minutes' => 3 * 60],
    ];

    /** Status paling lama berlaku 24 jam. */
    public const MAX_MINUTES = 24 * 60;

    protected $fillable = ['user_id', 'status', 'note', 'expires_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param  Builder<UserStatus>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('expires_at', '>', now());
    }

    public function isActive(): bool
    {
        return $this->expires_at->isFuture();
    }

    public function emoji(): string
    {
        return self::STATUSES[$this->status]['emoji'] ?? '•';
    }

    public function label(): string
    {
        return self::STATUSES[$this->status]['label'] ?? $this->status;
    }

    /**
     * Waktu berakhir default. "Tidur" di malam hari (18:00–04:59 lokal) berakhir
     * jam 07:00 lokal berikutnya; tidur siang 2 jam. Yang lain memakai lama default.
     */
    public static function defaultExpiry(string $status, User $user): CarbonImmutable
    {
        $now = CarbonImmutable::now($user->timezone ?: 'Asia/Jakarta');

        if ($status === 'sleep') {
            if ($now->hour >= 18 || $now->hour < 5) {
                $wake = $now->setTime(7, 0);

                return ($wake->lessThanOrEqualTo($now) ? $wake->addDay() : $wake)->utc();
            }

            return $now->addHours(2)->utc();
        }

        return $now->addMinutes(self::STATUSES[$status]['minutes'])->utc();
    }
}
