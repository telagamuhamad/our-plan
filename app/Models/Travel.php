<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCouple;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Travel extends Model
{
    use BelongsToCouple, HasFactory, SoftDeletes;

    protected $table = 'travels';

    protected $fillable = [
        'meeting_id',
        'destination',
        'visit_date',
        'completed',
    ];

    protected $appends = [
        'formatted_visit_date',
    ];

    public function meeting()
    {
        return $this->belongsTo(Meeting::class);
    }

    public function photos()
    {
        return $this->hasMany(TravelPhoto::class)->ordered();
    }

    /**
     * Get the primary photo for this travel
     */
    public function primaryPhoto()
    {
        return $this->hasOne(TravelPhoto::class)->oldestOfMany();
    }

    /**
     * Get all journals for this travel
     */
    public function journals()
    {
        return $this->hasMany(TravelJournal::class)->orderByDate();
    }

    public function getFormattedVisitDateAttribute()
    {
        return $this->visit_date
        ? Carbon::parse($this->visit_date)->format('j F Y')
        : '-';
    }

    /**
     * Couple pemilik data bila dibuat tanpa user login (meeting_id).
     */
    public function resolveCoupleIdFromOwner(): ?int
    {
        return static::coupleIdOf(Meeting::class, $this->meeting_id);
    }
}
