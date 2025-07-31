<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use App\Models\Client;
use App\Models\Branch;
use App\Models\SubscriptionPlan;
use App\Mail\SubscriptionReminder;
use App\Mail\BranchSubscriptionReminder;

class SendBranchSubscriptionReminders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:send-branch-subscription-reminders';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send subscription reminders for clients and branches';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $today = Carbon::today();

        // === Clients Reminder ===
        $clients = Client::whereNotNull('subscription_plan_id')
            ->whereNotNull('reminder_days_before')
            ->whereNotNull('subscription_end_date')
            ->get();

        foreach ($clients as $client) {
            $reminderDate = Carbon::parse($client->subscription_end_date)
                ->subDays($client->reminder_days_before);

            if ($today->equalTo($reminderDate)) {
                $plan = $client->subscriptionPlan;
                $daysLeft = Carbon::parse($client->subscription_end_date)->diffInDays($today);

                Mail::to($client->email)->send(new SubscriptionReminder($client, $plan, $daysLeft));
                $this->info("Reminder sent to client: {$client->email}");
            }
        }

        // === Branches Reminder ===
        $branches = Branch::whereNotNull('subscription_plan_id')
            ->whereNotNull('reminder_days_before')
            ->whereNotNull('subscription_end_date')
            ->get();

        foreach ($branches as $branch) {
            $reminderDate = Carbon::parse($branch->subscription_end_date)
                ->subDays($branch->reminder_days_before);

            if ($today->equalTo($reminderDate)) {
                $plan = $branch->subscriptionPlan;
                $daysLeft = Carbon::parse($branch->subscription_end_date)->diffInDays($today);

                Mail::to('branch@example.com')->send(new BranchSubscriptionReminder($branch, $plan, $daysLeft));
                $this->info("Reminder sent to branch: {$branch->name}");
            }
        }
    }
}
