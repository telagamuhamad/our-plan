<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Ide date online. couple_id null = ide bawaan untuk semua couple.
 * Tidak memakai BelongsToCouple karena ide bawaan harus ikut terlihat.
 */
class DateIdea extends Model
{
    protected $fillable = ['couple_id', 'title', 'category'];

    public function scopeVisibleTo(Builder $query, ?int $coupleId): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('couple_id')->orWhere('couple_id', $coupleId));
    }
}
