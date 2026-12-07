<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCouple;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Surat "Buka Saat…". Isi hanya dikirim ke penerima setelah surat dibuka.
 * unlock_type: date (pada unlock_at), mood (saat mood penerima hari ini sedang turun), manual (kapan saja).
 */
class Letter extends Model
{
    use BelongsToCouple, SoftDeletes;

    public const TYPES = ['date', 'mood', 'manual'];

    /** Mood yang dianggap "lagi butuh dihibur". */
    public const LOW_MOODS = ['sad', 'angry', 'tired', 'anxious'];

    protected $fillable = ['sender_id', 'recipient_id', 'title', 'content', 'unlock_type', 'unlock_at'];

    protected $casts = ['unlock_at' => 'datetime', 'opened_at' => 'datetime', 'unlock_notified_at' => 'datetime'];

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /** Apakah penerima sudah boleh membukanya sekarang. */
    public function isUnlockedFor(User $user): bool
    {
        if ($user->id !== $this->recipient_id) {
            return false;
        }

        return match ($this->unlock_type) {
            'date' => $this->unlock_at !== null && $this->unlock_at->lte(now()),
            'mood' => DailyMoodCheckIn::where('user_id', $user->id)
                ->whereDate('check_in_date', $user->localToday()->toDateString())
                ->whereIn('mood', self::LOW_MOODS)
                ->exists(),
            default => true,
        };
    }
}
