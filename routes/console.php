<?php

use App\Console\Commands\GenerateDailyQuestion;
use App\Console\Commands\ProcessRecurringSavings;
use App\Console\Commands\SendMeetingReminders;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Dipindahkan dari App\Console\Kernel (Laravel 10).
Schedule::command(SendMeetingReminders::class)->dailyAt('08:00');
Schedule::command(GenerateDailyQuestion::class)->dailyAt('06:00');
Schedule::command(ProcessRecurringSavings::class)->dailyAt('00:30');
