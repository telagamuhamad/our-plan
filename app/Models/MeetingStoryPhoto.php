<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCouple;
use App\Support\Media\MediaStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeetingStoryPhoto extends Model
{
    use BelongsToCouple;

    protected $fillable = ['meeting_story_id', 'photo_path', 'thumb_path', 'width', 'height', 'mime_type', 'size_bytes', 'order'];

    protected $casts = [
        'width' => 'integer',
        'height' => 'integer',
        'size_bytes' => 'integer',
        'order' => 'integer',
    ];

    public function story(): BelongsTo
    {
        return $this->belongsTo(MeetingStory::class, 'meeting_story_id');
    }

    public function getUrlAttribute(): ?string
    {
        return app(MediaStorage::class)->url($this->photo_path);
    }

    public function getThumbUrlAttribute(): ?string
    {
        return app(MediaStorage::class)->url($this->thumb_path ?? $this->photo_path);
    }

    public function resolveCoupleIdFromOwner(): ?int
    {
        return static::coupleIdOf(MeetingStory::class, $this->meeting_story_id);
    }
}
