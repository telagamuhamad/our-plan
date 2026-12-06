<?php

namespace App\Models;

use App\Models\Scopes\CoupleScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

/**
 * Kategori tabungan. Kategori bawaan (is_default, couple_id NULL) terlihat oleh
 * semua couple dan tidak bisa diubah; kategori buatan sendiri milik satu couple.
 */
class SavingCategory extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'icon',
        'color',
        'description',
        'is_default',
        'sort_order',
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        // Saat ada user login: hanya kategori bawaan + milik couple sendiri.
        static::addGlobalScope('visible_to_couple', function (Builder $builder) {
            if (! Auth::hasUser()) {
                return;
            }

            $coupleId = CoupleScope::currentCoupleId();

            $builder->where(function (Builder $query) use ($builder, $coupleId) {
                $query->whereNull($builder->qualifyColumn('couple_id'));

                if ($coupleId !== null) {
                    $query->orWhere($builder->qualifyColumn('couple_id'), $coupleId);
                }
            });
        });

        static::creating(function (SavingCategory $category) {
            if (! $category->is_default && $category->couple_id === null) {
                $category->couple_id = CoupleScope::currentCoupleId();
            }
        });
    }

    public function couple(): BelongsTo
    {
        return $this->belongsTo(Couple::class);
    }

    public function savings()
    {
        return $this->hasMany(Saving::class, 'category_id');
    }

    /**
     * Kategori yang boleh diubah/dihapus oleh user ini.
     */
    public function isEditableBy(User $user): bool
    {
        return ! $this->is_default
            && $this->couple_id !== null
            && (int) $this->couple_id === (int) $user->couple_id;
    }

    public function scopeDefault($query)
    {
        return $query->where('is_default', true);
    }

    public function scopeCustom($query)
    {
        return $query->where('is_default', false);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }
}
