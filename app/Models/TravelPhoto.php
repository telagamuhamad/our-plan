<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCouple;
use App\Support\Media\MediaStorage;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class TravelPhoto extends Model
{
    use BelongsToCouple, HasFactory, SoftDeletes;

    protected $table = 'travel_photos';

    protected $fillable = [
        'travel_id',
        'uploaded_by',
        'photo_path',
        'thumb_path',
        'width',
        'height',
        'mime_type',
        'size_bytes',
        'caption',
        'order',
    ];

    protected $casts = [
        'order' => 'integer',
        'width' => 'integer',
        'height' => 'integer',
        'size_bytes' => 'integer',
    ];

    /**
     * Get the travel that owns the photo.
     */
    public function travel()
    {
        return $this->belongsTo(Travel::class);
    }

    /**
     * Get the user who uploaded the photo.
     */
    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * Signed URL foto (disk privat "media").
     */
    public function getUrlAttribute(): ?string
    {
        return app(MediaStorage::class)->url($this->photo_path);
    }

    /**
     * Signed URL thumbnail; foto lama tanpa thumbnail memakai foto aslinya.
     */
    public function getThumbUrlAttribute(): ?string
    {
        return app(MediaStorage::class)->url($this->thumb_path ?? $this->photo_path);
    }

    /**
     * Scope to get photos by travel
     */
    public function scopeByTravel($query, $travelId)
    {
        return $query->where('travel_id', $travelId);
    }

    /**
     * Scope to order by custom order
     */
    public function scopeOrdered($query)
    {
        return $query->orderBy('order')->orderBy('created_at');
    }

    /**
     * Couple pemilik data bila dibuat tanpa user login (travel_id, lalu uploaded_by).
     */
    public function resolveCoupleIdFromOwner(): ?int
    {
        return static::coupleIdOf(Travel::class, $this->travel_id) ?? static::coupleIdOf(User::class, $this->uploaded_by);
    }
}
