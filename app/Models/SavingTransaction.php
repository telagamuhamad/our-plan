<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCouple;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SavingTransaction extends Model
{
    use BelongsToCouple, HasFactory, SoftDeletes;

    protected $table = 'saving_transactions';

    protected $fillable = [
        'saving_id',
        'type',
        'amount',
        'note',
        'actor_user_id',
    ];

    protected $casts = [
        // Uang: rupiah utuh (integer), lihat migration convert_money_columns_to_integer.
        'amount' => 'integer',
    ];

    public function savingData()
    {
        return $this->belongsTo(Saving::class, 'saving_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /**
     * Couple pemilik data bila dibuat tanpa user login (saving_id, lalu actor_user_id).
     */
    public function resolveCoupleIdFromOwner(): ?int
    {
        return static::coupleIdOf(Saving::class, $this->saving_id) ?? static::coupleIdOf(User::class, $this->actor_user_id);
    }
}
