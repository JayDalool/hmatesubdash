<?php

namespace App\Console\Commands;

use App\Models\AccessRequest;
use Illuminate\Console\Command;

class ExpireAccess extends Command
{
    protected $signature = 'access:expire';

    protected $description = 'End approved or active live-access windows whose time is up';

    public function handle(): int
    {
        $due = AccessRequest::whereIn('status', AccessRequest::LIVE)->where('expires_at', '<=', now())->get();
        $expired = 0;

        foreach ($due as $access) {
            // A close or revoke that landed after the read above keeps its own ending.
            $changed = AccessRequest::whereKey($access->id)->whereIn('status', AccessRequest::LIVE)
                ->update(['status' => 'expired', 'ended_at' => $access->expires_at]);
            if (! $changed) {
                continue;
            }
            $expired++;
            activity('access')->performedOn($access)
                ->withProperties(['number' => $access->number, 'client_id' => $access->client_id, 'status' => 'expired'])
                ->log('Access expired');
        }

        $this->info("Expired: {$expired}");

        return self::SUCCESS;
    }
}
