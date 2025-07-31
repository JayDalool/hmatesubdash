<?php
namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use App\Console\Commands\SendSubscriptionReminders;

class Kernel extends ConsoleKernel
{
    protected $commands = [
        SendSubscriptionReminders::class,
    ];

    protected function schedule(Schedule $schedule)
    {
        $schedule->command('app:send-subscription-reminders')->dailyAt('08:00');
        $schedule->command('app:send-branch-subscription-reminders')->daily();

    }

    protected function commands()
    {
        $this->load(__DIR__.'/Commands');
    }
}
