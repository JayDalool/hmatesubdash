<?php

namespace App\Console\Commands;

use App\Mail\BackupsAtRisk;
use App\Models\BackupTarget;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class ReportBackups extends Command
{
    protected $signature = 'backups:report';

    protected $description = 'Email the list of failed, out-of-date or unconfigured backups (BACKUPS_NOTIFY)';

    public function handle(): int
    {
        $atRisk = BackupTarget::with(['client', 'branch'])->get()->filter->atRisk()->values();
        $this->info("Backups at risk: {$atRisk->count()}");

        if ($atRisk->isNotEmpty() && ($to = \App\Support\Settings::backupNotify())) {
            Mail::to($to)->send(new BackupsAtRisk($atRisk));
            $this->info('Report emailed.');
        }

        return self::SUCCESS;
    }
}
