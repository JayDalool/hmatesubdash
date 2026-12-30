<?php

namespace App\Console\Commands;

use App\Mail\PaymentsOverdue;
use App\Models\Contract;
use App\Models\PaymentInstalment;
use App\Support\Overview;
use App\Support\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class ReportOverduePayments extends Command
{
    protected $signature = 'payments:overdue';

    protected $description = 'Email the list of contract instalments past their due date (OVERDUE_NOTIFY)';

    public function handle(): int
    {
        // The contracts the dashboard's overdue figure counts, so the email total matches it.
        $instalments = Contract::with(['client:id,name', 'instalments', 'payments'])
            ->whereIn('status', Overview::OPEN_CONTRACT_STATUSES)->get()
            ->flatMap(fn (Contract $contract) => $contract->schedule()
                ->filter(fn (PaymentInstalment $i) => $i->status() === 'overdue')
                ->each(fn (PaymentInstalment $i) => $i->setRelation('contract', $contract)))
            ->sortBy([['due_date', 'asc'], ['contract_id', 'asc'], ['id', 'asc']])->values();
        $this->info("Overdue instalments: {$instalments->count()}");

        if ($instalments->isNotEmpty() && ($to = Settings::overdueNotify())) {
            Mail::to($to)->send(new PaymentsOverdue($instalments));
            $this->info('Report emailed.');
        }

        return self::SUCCESS;
    }
}
