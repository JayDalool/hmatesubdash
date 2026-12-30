<?php

return [

    // Currency new quotations and contracts start with; each record keeps its own.
    'default_currency' => env('DEFAULT_CURRENCY', 'USD'),

    // Attachments are stored on this disk, outside the public folder, and served only
    // to users with permission.
    'attachments_disk' => env('ATTACHMENTS_DISK', 'local'),

    'attachment_max_kb' => 10240,

    'attachment_types' => ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt'],

    // Comma-separated addresses for the daily list of overdue instalments. Empty: no email.
    'overdue_notify' => array_values(array_filter(array_map('trim', explode(',', (string) env('OVERDUE_NOTIFY', ''))))),

];
