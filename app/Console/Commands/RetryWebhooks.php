<?php

namespace App\Console\Commands;

use App\Services\TicketWebhooks;
use Illuminate\Console\Command;

class RetryWebhooks extends Command
{
    protected $signature = 'webhooks:retry';

    protected $description = 'Retry webhook deliveries to H-Mate installations that are due';

    public function handle(): int
    {
        $count = TicketWebhooks::retryDue();
        $this->info("Deliveries tried: {$count}");

        return self::SUCCESS;
    }
}
