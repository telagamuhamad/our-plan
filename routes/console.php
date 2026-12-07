<?php

use App\Console\Commands\GenerateDailyQuestion;
use App\Console\Commands\ProcessRecurringSavings;
use App\Console\Commands\RemindDailyQuestion;
use App\Console\Commands\SendLdrReminders;
use App\Console\Commands\SendMeetingReminders;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Dipindahkan dari App\Console\Kernel (Laravel 10).
// Timezone app sekarang UTC, jadi jam jadwal dikunci ke WIB secara eksplisit
// supaya tetap jalan di jam yang sama seperti sebelumnya.
Schedule::command(SendMeetingReminders::class)->dailyAt('08:00')->timezone('Asia/Jakarta');
Schedule::command(GenerateDailyQuestion::class)->dailyAt('06:00')->timezone('Asia/Jakarta');
Schedule::command(ProcessRecurringSavings::class)->dailyAt('00:30')->timezone('Asia/Jakarta');

// Tiap jam: hanya user yang jam lokalnya 07:00 yang diproses (dua timezone berbeda).
Schedule::command(RemindDailyQuestion::class)->hourly()->withoutOverlapping();
Schedule::command(SendLdrReminders::class)->everyFiveMinutes()->withoutOverlapping();
Schedule::command(SendLdrReminders::class, ['--special-dates'])->hourly()->withoutOverlapping();
