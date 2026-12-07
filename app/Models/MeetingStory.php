<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCouple;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cerita Ketemuan: highlight satu orang untuk satu ketemuan (+ maks. 3 foto).
 */
class MeetingStory extends Model
{
    use BelongsToCouple;

    public const MAX_PHOTOS = 3;

    protected $fillable = ['meeting_id', 'user_id', 'highlight'];

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(MeetingStoryPhoto::class)->orderBy('order')->orderBy('id');
    }

    public function resolveCoupleIdFromOwner(): ?int
    {
        return static::coupleIdOf(Meeting::class, $this->meeting_id);
    }
}
