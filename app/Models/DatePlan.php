<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCouple;
use Illuminate\Database\Eloquent\Model;

/**
 * Jadwal teleponan / date (waktu disimpan UTC, ditampilkan di zona masing-masing).
 */
class DatePlan extends Model
{
    use BelongsToCouple;

    public const KINDS = ['call', 'online_date', 'offline'];

    protected $fillable = ['title', 'kind', 'starts_at', 'duration_minutes', 'note', 'meeting_id', 'created_by'];

    protected $casts = ['starts_at' => 'datetime', 'reminded_at' => 'datetime'];
}
