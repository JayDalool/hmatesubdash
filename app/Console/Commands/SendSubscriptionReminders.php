<?php

namespace App\Console\Commands;

use App\Mail\SubscriptionEndingReminder;
use App\Support\Settings;
use App\Models\ClientProductSubscription;
use App\Models\Contact;
use App\Models\ReminderLog;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

class SendSubscriptionReminders extends Command
{
    protected $signature = 'reminders:send {--dry-run : List what would be sent without sending or recording anything}';

    protected $description = 'Email reminders for subscriptions that end soon (recipients and days on the Settings page)';

    public function handle(): int
    {
        $thresholds = collect(Settings::reminderDays())->filter(fn ($d) => $d >= 0)->unique()->sort()->values();

        if ($thresholds->isEmpty()) {
            $this->warn('No reminder days configured.');

            return self::SUCCESS;
        }

        $today = Carbon::today();
        $dryRun = (bool) $this->option('dry-run');
        $sent = 0;
        $failed = 0;

        $subscriptions = ClientProductSubscription::with(['client', 'branch', 'product', 'plan'])
            ->whereNotIn('status', ClientProductSubscription::MANUAL_STATUSES)
            ->whereNotNull('end_date')
            // whereDate: SQLite stores date-cast values with a time, so plain string bounds miss the last day.
            ->whereDate('end_date', '>=', $today->toDateString())
            ->whereDate('end_date', '<=', $today->copy()->addDays($thresholds->max())->toDateString())
            ->get();

        foreach ($subscriptions as $subscription) {
            $daysLeft = (int) $today->diffInDays($subscription->end_date, false);

            // The nearest reminder day still ahead. Earlier ones that were missed are skipped,
            // so a late run sends one email, not three.
            $threshold = $thresholds->first(fn ($d) => $d >= $daysLeft);
            $kind = "ends_in_{$threshold}";

            if ($this->alreadySent($subscription, $kind) || $this->isRenewed($subscription)) {
                continue;
            }

            // Reminders go to JCT's own addresses (Settings). Customer contacts get them only when
            // that is switched on; JCT's addresses then get a copy.
            $internal = collect(Settings::reminderRecipients());
            $customers = Settings::remindCustomers() ? $this->recipients($subscription) : collect();
            $recipients = $customers->merge($internal)->unique()->values();
            $label = "{$subscription->client->name} · {$subscription->product?->name}"
                . ($subscription->branch ? " · {$subscription->branch->name}" : '')
                . " · ends {$subscription->end_date->toDateString()} ({$daysLeft}d)";

            if ($recipients->isEmpty()) {
                $this->warn("No reminder address set on the Settings page" . (Settings::remindCustomers() ? ' and no customer contact with an email' : '') . ": {$label}");

                continue;
            }

            if ($dryRun) {
                $this->line("Would send {$kind}: {$label} -> " . $recipients->implode(', '));

                continue;
            }

            // One bad address or a mail server hiccup must not stop the reminders after it. Nothing
            // is logged, so this one is tried again on the next run.
            try {
                if ($customers->isNotEmpty()) {
                    $mail = Mail::to($customers->all());
                    if ($internal->diff($customers)->isNotEmpty()) {
                        $mail->bcc($internal->diff($customers)->values()->all());
                    }
                    $mail->send(new SubscriptionEndingReminder($subscription, $daysLeft, forCustomer: true));
                } else {
                    Mail::to($internal->all())->send(new SubscriptionEndingReminder($subscription, $daysLeft, forCustomer: false));
                }
            } catch (\Throwable $e) {
                report($e);
                $this->error("Not sent {$kind}: {$label}: {$e->getMessage()}");
                $failed++;

                continue;
            }

            ReminderLog::create([
                'client_id' => $subscription->client_id,
                'remindable_type' => $subscription->getMorphClass(),
                'remindable_id' => $subscription->id,
                'kind' => $kind,
                'end_date' => $subscription->end_date->toDateString(),
                'recipients' => $recipients->values()->all(),
                'sent_at' => now(),
            ]);

            $this->info("Sent {$kind}: {$label}");
            $sent++;
        }

        $this->info($dryRun ? 'Dry run: nothing sent.' : "Reminders sent: {$sent}");

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function alreadySent(ClientProductSubscription $subscription, string $kind): bool
    {
        return ReminderLog::where('remindable_type', $subscription->getMorphClass())
            ->where('remindable_id', $subscription->id)
            ->where('kind', $kind)
            ->whereDate('end_date', $subscription->end_date->toDateString())
            ->exists();
    }

    // A renewal entered as a new row starts after this one and runs past it, so this one needs no
    // reminder. Two rows that start together are separate subscriptions, not a renewal.
    private function isRenewed(ClientProductSubscription $subscription): bool
    {
        return ClientProductSubscription::where('client_id', $subscription->client_id)
            ->where('product_id', $subscription->product_id)
            ->where(fn ($q) => $subscription->branch_id
                ? $q->where('branch_id', $subscription->branch_id)
                : $q->whereNull('branch_id'))
            ->where('id', '!=', $subscription->id)
            ->whereNotIn('status', ['cancelled', 'terminated'])
            ->whereDate('start_date', '>', $subscription->start_date?->toDateString() ?? '0000-01-01')
            ->whereDate('end_date', '>', $subscription->end_date->toDateString())
            ->exists();
    }

    // The branch's contacts for a branch subscription, falling back to the client's own
    // contacts; the client's own contacts for a client-wide one.
    private function recipients(ClientProductSubscription $subscription): Collection
    {
        $emails = fn ($query) => $query->whereNotNull('email')->where('email', '!=', '')
            ->pluck('email')->map(fn ($e) => trim($e))->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->unique()->values();

        if ($subscription->branch_id) {
            $branchEmails = $emails(Contact::where('branch_id', $subscription->branch_id));
            if ($branchEmails->isNotEmpty()) {
                return $branchEmails;
            }
        }

        return $emails(Contact::where('client_id', $subscription->client_id)->whereNull('branch_id'));
    }
}
