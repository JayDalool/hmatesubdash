<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Client;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use App\Mail\SubscriptionReminder;


class SendSubscriptionReminders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:send-subscription-reminders';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Execute the console command.
     */

    public function handle()
    {
        $today = Carbon::today();

        $clients = Client::whereNotNull('subscription_plan_id')
            ->whereNotNull('reminder_days_before')
            ->whereNotNull('subscription_end_date')
            ->get();

        foreach ($clients as $client) {
            $reminderDate = Carbon::parse($client->subscription_end_date)
                ->subDays($client->reminder_days_before);

            if ($today->equalTo($reminderDate)) {
                $plan = $client->subscriptionPlan;
                $daysLeft = Carbon::parse($client->subscription_end_date)->diffInDays(Carbon::today());

                Mail::to($client->email)->send(new SubscriptionReminder($client, $plan, $daysLeft));
                $this->info("Reminder sent to: {$client->email}");
            }
        }

    }
}


