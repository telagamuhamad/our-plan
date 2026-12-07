<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCouple;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Tanggal spesial (anniversary, ulang tahun, lainnya). Bisa berulang tiap tahun.
 */
class SpecialDate extends Model
{
    use BelongsToCouple;

    public const KINDS = ['anniversary', 'birthday', 'other'];

    protected $fillable = ['title', 'date', 'kind', 'repeats_yearly', 'created_by'];

    protected $casts = ['date' => 'date', 'repeats_yearly' => 'boolean'];

    protected $attributes = ['kind' => 'other', 'repeats_yearly' => true];

    /** Kejadian berikutnya (hari ini termasuk), atau null bila sekali saja dan sudah lewat. */
    public function nextOccurrence(CarbonImmutable $today): ?CarbonImmutable
    {
        $date = CarbonImmutable::parse($this->date->toDateString());

        if (! $this->repeats_yearly) {
            return $date->lt($today) ? null : $date;
        }

        $next = $date->setYear($today->year);

        return $next->lt($today) ? $date->setYear($today->year + 1) : $next;
    }

    /** Ulang tahun ke-berapa pada kejadian berikutnya (null bila tidak berulang). */
    public function yearsAt(CarbonImmutable $occurrence): ?int
    {
        return $this->repeats_yearly ? $occurrence->year - $this->date->year : null;
    }
}
