<?php

return [

    'types' => ['local' => 'Local', 'cloud' => 'Cloud', 'nas' => 'NAS', 'other' => 'Other'],

    'statuses' => [
        'successful' => 'Successful',
        'failed' => 'Failed',
        'pending' => 'Pending',
        'not_configured' => 'Not configured',
    ],

    // A backup is out of date when its last success is older than its expected interval plus this.
    'grace_hours' => (int) env('BACKUP_GRACE_HOURS', 12),

    // Comma-separated addresses for the daily list of backups at risk. Empty: no email.
    'notify' => array_values(array_filter(array_map('trim', explode(',', (string) env('BACKUPS_NOTIFY', ''))))),

];
