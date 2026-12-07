<?php

namespace App\Console\Commands;

use App\Models\DailyQuestion;
use App\Models\User;
use App\Services\PushService;
use App\Support\Push\PushMessage;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Push "Pertanyaan hari ini sudah ada" jam 07:00 waktu lokal masing-masing
 * (REVAMP_PLAN 4.4). Dijalankan tiap jam; hanya user yang jam lokalnya 7 yang diproses.
 * Hanya push (tidak menambah baris notifikasi), dan dilewati bila sudah menjawab.
 */
class RemindDailyQuestion extends Command
{
    protected $signature = 'questions:remind {--hour=7 : Jam lokal pengiriman}';

    protected $description = 'Kirim push pengingat pertanyaan harian ke user yang jam lokalnya sesuai';

    public function handle(PushService $push): int
    {
        if (! $push->isConfigured()) {
            return self::SUCCESS;
        }

        $hour = (int) $this->option('hour');
        $sent = 0;

        User::query()
            ->withActiveCouple()
            ->whereHas('pushSubscriptions')
            ->with('couple')
            ->each(function (User $user) use ($push, $hour, &$sent) {
                if (CarbonImmutable::now($user->timezone ?: 'Asia/Jakarta')->hour !== $hour) {
                    return;
                }

                // Console tidak punya user login, jadi scope couple dipasang manual.
                $question = DailyQuestion::query()
                    ->where('couple_id', $user->couple_id)
                    ->whereDate('question_date', $user->localToday()->toDateString())
                    ->first();

                $slot = $user->couple->isUserOne($user) ? 'one' : 'two';

                if ($question?->{"answer_{$slot}"} !== null) {
                    return;
                }

                $push->toUser($user, new PushMessage(
                    title: __('api.push.question_title'),
                    body: $question ? Str::limit($question->question, 120) : __('api.push.question_body'),
                    path: '/?sheet=question',
                    tag: 'question-today',
                ));
                $sent++;
            });

        $this->info("Pengingat pertanyaan diantrekan untuk {$sent} user.");

        return self::SUCCESS;
    }
}
