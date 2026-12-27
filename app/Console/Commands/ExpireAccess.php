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

        foreach ($due as $access) {
            $access->status = 'expired';
            $access->ended_at = $access->expires_at;
            $access->save();
            activity('access')->performedOn($access)
                ->withProperties(['number' => $access->number, 'client_id' => $access->client_id, 'status' => 'expired'])
                ->log('Access expired');
        }

        $this->info("Expired: {$due->count()}");

        return self::SUCCESS;
    }
}
