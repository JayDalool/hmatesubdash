<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Needs the server cron entry: * * * * * cd /path/to/app && php artisan schedule:run
Schedule::command('reminders:send')
    ->dailyAt(config('reminders.send_at'))
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('webhooks:retry')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('backups:report')
    ->dailyAt(config('reminders.send_at'))
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('payments:overdue')
    ->dailyAt(config('reminders.send_at'))
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('access:expire')->everyMinute()->withoutOverlapping();
