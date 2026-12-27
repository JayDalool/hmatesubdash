<?php

return [

    'statuses' => [
        'new' => 'New',
        'open' => 'Open',
        'in_progress' => 'In Progress',
        'pending_customer' => 'Pending Customer',
        'resolved' => 'Resolved',
        'closed' => 'Closed',
    ],

    // Targets in calendar hours from when the ticket arrived. A ticket past a target is shown as
    // overdue. Change them here until Somar confirms the real ones.
    'priorities' => [
        'low' => ['label' => 'Low', 'first_response_hours' => 24, 'resolution_hours' => 120],
        'medium' => ['label' => 'Medium', 'first_response_hours' => 8, 'resolution_hours' => 72],
        'high' => ['label' => 'High', 'first_response_hours' => 4, 'resolution_hours' => 24],
        'critical' => ['label' => 'Critical', 'first_response_hours' => 1, 'resolution_hours' => 8],
    ],

    'departments' => ['Support', 'Technical', 'Development', 'Accounts'],

    // Comma-separated addresses emailed when a ticket arrives from H-Mate. Empty: no email.
    'notify' => array_values(array_filter(array_map('trim', explode(',', (string) env('TICKETS_NOTIFY', ''))))),

    'api' => [
        'requests_per_minute' => (int) env('TICKETS_API_PER_MINUTE', 120),
        'max_attachment_kb' => 5120,
        'max_attachments' => 5,
    ],

    // Failed webhook deliveries are retried after these delays (minutes), then marked failed.
    'webhook_retry_minutes' => [1, 5, 15, 30, 60, 120, 240, 480],
    'webhook_timeout_seconds' => 5,

];
