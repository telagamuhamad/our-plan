<?php

namespace App\Console\Commands;

use App\Enums\NotificationType;
use App\Models\DatePlan;
use App\Models\Letter;
use App\Models\Notification;
use App\Models\Scopes\CoupleScope;
use App\Models\SpecialDate;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Pengingat Fase 5:
 * - jadwal call/date: 15 menit sebelum mulai (dijalankan tiap 5 menit),
 * - surat bertanggal: saat sudah bisa dibuka,
 * - tanggal spesial (--special-dates, tiap jam): H-7, H-1, hari-H pukul 08:00 waktu lokal tiap user.
 */
class SendLdrReminders extends Command
{
    protected $signature = 'app:send-ldr-reminders {--special-dates : Kirim pengingat tanggal spesial untuk user yang sedang pukul 08:00}';

    protected $description = 'Pengingat jadwal call, surat yang terbuka, dan tanggal spesial';

    public function handle(): int
    {
        if ($this->option('special-dates')) {
            $this->specialDates();

            return self::SUCCESS;
        }

        $this->datePlans();
        $this->letters();

        return self::SUCCESS;
    }

    private function datePlans(): void
    {
        DatePlan::withoutGlobalScope(CoupleScope::class)
            ->whereNull('reminded_at')
            ->whereBetween('starts_at', [now(), now()->addMinutes(16)])
            ->get()
            ->each(function (DatePlan $plan) {
                $plan->forceFill(['reminded_at' => now()])->save();
                User::where('couple_id', $plan->couple_id)->get()->each(fn (User $user) => Notification::create([
                    'user_id' => $user->id,
                    'couple_id' => $plan->couple_id,
                    'type' => NotificationType::DatePlanReminder,
                    'message' => __('api.date_plan.reminder', ['title' => $plan->title]),
                    'link' => '/plans?tab=dates',
                ]));
            });
    }

    private function letters(): void
    {
        Letter::withoutGlobalScope(CoupleScope::class)
            ->with('sender')
            ->where('unlock_type', 'date')
            ->whereNull('opened_at')
            ->whereNull('unlock_notified_at')
            ->where('unlock_at', '<=', now())
            ->get()
            ->each(function (Letter $letter) {
                $letter->forceFill(['unlock_notified_at' => now()])->save();
                Notification::create([
                    'user_id' => $letter->recipient_id,
                    'couple_id' => $letter->couple_id,
                    'type' => NotificationType::LetterUnlocked,
                    'actor_id' => $letter->sender_id,
                    'message' => __('api.letter.unlocked', ['title' => $letter->title, 'name' => $letter->sender?->name]),
                    'link' => "/letters/{$letter->id}",
                ]);
            });
    }

    private function specialDates(): void
    {
        User::whereNotNull('couple_id')->get()
            ->filter(fn (User $user) => now()->setTimezone($user->timezone ?? 'Asia/Jakarta')->hour === 8)
            ->each(function (User $user) {
                $today = $user->localToday()->startOfDay();
                SpecialDate::withoutGlobalScope(CoupleScope::class)->where('couple_id', $user->couple_id)->get()
                    ->each(function (SpecialDate $date) use ($user, $today) {
                        $next = $date->nextOccurrence($today);
                        $days = $next ? (int) $today->diffInDays($next) : null;
                        if (! in_array($days, [0, 1, 7], true)) {
                            return;
                        }
                        Notification::create([
                            'user_id' => $user->id,
                            'couple_id' => $user->couple_id,
                            'type' => NotificationType::SpecialDate,
                            'message' => $days === 0
                                ? __('api.special_date.today', ['title' => $date->title])
                                : __('api.special_date.soon', ['title' => $date->title, 'days' => $days]),
                            'link' => '/us/dates',
                        ]);
                    });
            });
    }
}
