<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\Media\MediaStorage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'username',
        'password',
        'couple_id',
        'avatar_url',
        'avatar_path',
        'timezone',
        'quiet_hours_start',
        'quiet_hours_end',
    ];

    /**
     * Foto profil: signed URL bila diunggah ke disk privat (avatar_path),
     * atau URL eksternal lama apa adanya.
     */
    protected function avatarUrl(): Attribute
    {
        return Attribute::get(fn (?string $value) => $this->avatar_path
            ? app(MediaStorage::class)->url($this->avatar_path)
            : $value);
    }

    /**
     * Tanggal hari ini menurut zona waktu user (bukan zona waktu server).
     */
    public function localToday(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone ?: 'Asia/Jakarta')->startOfDay();
    }

    /**
     * Bila `$at` jatuh di jam tenang user, kapan jam tenang itu selesai (UTC).
     * Jam tenang memakai jam lokal user dan boleh melewati tengah malam (22:00–07:00).
     */
    public function quietHoursEndAfter(CarbonImmutable $at): ?CarbonImmutable
    {
        if (! $this->quiet_hours_start || ! $this->quiet_hours_end) {
            return null;
        }

        $local = $at->setTimezone($this->timezone ?: 'Asia/Jakarta');
        [$startH, $startM] = array_map('intval', explode(':', $this->quiet_hours_start));
        [$endH, $endM] = array_map('intval', explode(':', $this->quiet_hours_end));
        $start = $local->setTime($startH, $startM);
        $end = $local->setTime($endH, $endM);

        if ($start->equalTo($end)) {
            return null;
        }

        if ($start->lessThan($end)) {
            // Contoh 13:00–15:00, dalam satu hari.
            return $local->greaterThanOrEqualTo($start) && $local->lessThan($end) ? $end->utc() : null;
        }

        // Melewati tengah malam, contoh 22:00–07:00.
        if ($local->greaterThanOrEqualTo($start)) {
            return $end->addDay()->utc();
        }

        return $local->lessThan($end) ? $end->utc() : null;
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'avatar_path',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    /**
     * Get the couple that the user belongs to.
     */
    public function couple()
    {
        return $this->belongsTo(Couple::class);
    }

    public function pushSubscriptions()
    {
        return $this->hasMany(PushSubscription::class);
    }

    /**
     * Status kesibukan terakhir (bisa sudah kedaluwarsa; pakai activeStatus()).
     */
    public function status()
    {
        return $this->hasOne(UserStatus::class);
    }

    public function activeStatus(): ?UserStatus
    {
        $status = $this->relationLoaded('status') ? $this->status : $this->status()->first();

        return $status?->isActive() ? $status : null;
    }

    /**
     * Get the partner of this user.
     */
    public function partner()
    {
        if (! $this->couple) {
            return null;
        }

        return $this->couple->getPartner($this);
    }

    /**
     * Check if the user has an active couple.
     */
    public function hasActiveCouple(): bool
    {
        return $this->couple && $this->couple->isActive();
    }

    /**
     * Check if the user is user one in the couple.
     */
    public function isUserOne(): bool
    {
        return $this->couple && $this->couple->user_one_id === $this->id;
    }

    /**
     * Check if the user is user two in the couple.
     */
    public function isUserTwo(): bool
    {
        return $this->couple && $this->couple->user_two_id === $this->id;
    }

    /**
     * Check if the user belongs to any couple (pending or active).
     */
    public function hasCouple(): bool
    {
        return $this->couple !== null;
    }

    /**
     * Scope to get users without a couple.
     */
    public function scopeWithoutCouple($query)
    {
        return $query->whereNull('couple_id');
    }

    /**
     * Scope to get users with a couple.
     */
    public function scopeWithCouple($query)
    {
        return $query->whereNotNull('couple_id');
    }

    /**
     * Scope to get users with an active couple.
     */
    public function scopeWithActiveCouple($query)
    {
        return $query->whereHas('couple', function ($query) {
            $query->where('status', 'active');
        });
    }

    /**
     * Get timeline posts created by the user.
     */
    public function timelinePosts()
    {
        return $this->hasMany(TimelinePost::class, 'user_id');
    }

    /**
     * Get reactions made by the user.
     */
    public function postReactions()
    {
        return $this->hasMany(PostReaction::class);
    }

    /**
     * Get comments made by the user.
     */
    public function postComments()
    {
        return $this->hasMany(PostComment::class);
    }

    /**
     * Get notifications for the user.
     */
    public function notifications()
    {
        return $this->hasMany(Notification::class)->orderBy('created_at', 'desc');
    }

    /**
     * Get unread notifications for the user.
     */
    public function unreadNotifications()
    {
        return $this->hasMany(Notification::class)->unread()->orderBy('created_at', 'desc');
    }

    /**
     * Get unread notifications count.
     */
    public function unreadNotificationsCount(): int
    {
        return $this->unreadNotifications()->count();
    }

    /**
     * Get mood check-ins for the user.
     */
    public function moodCheckIns()
    {
        return $this->hasMany(DailyMoodCheckIn::class)->orderBy('check_in_date', 'desc');
    }

    /**
     * Get today's mood check-in for the user.
     */
    public function todayMoodCheckIn()
    {
        return $this->hasOne(DailyMoodCheckIn::class)->where('check_in_date', today()->toDateString());
    }
}
