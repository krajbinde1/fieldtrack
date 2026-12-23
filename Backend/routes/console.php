<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Mobilizer GPS and connectivity alerts. Production must run `php artisan schedule:run` every minute.
Schedule::command('presence:monitor')->everyMinute();

// Task due-today and overdue alerts. Production must keep `php artisan schedule:run` on the existing cron.
// Do not change production crontab from this repository change; only register the scheduled command.
Schedule::command('tasks:notify-due')->dailyAt('08:00')->timezone('Asia/Kolkata');
