<?php

return [

    // Defaults until the Settings page is saved; after that the Settings page wins.

    // Days before a subscription ends on which a reminder is sent. Each one is sent once.
    // If a day is missed (server down, subscription added late), the nearest one still ahead
    // is sent instead, so a subscription added 2 days before its end gets the 3-day email.
    'days_before_end' => array_map('intval', explode(',', env('REMINDER_DAYS_BEFORE_END', '30,14,3'))),

    // Internal addresses (comma-separated) that receive every reminder.
    'recipients' => env('REMINDER_RECIPIENTS'),

    // Also email the customer's own contacts (the recipients above then get a copy).
    'email_customers' => (bool) env('REMINDER_EMAIL_CUSTOMERS', false),

    // Time of day (server time) the scheduler sends reminders.
    'send_at' => env('REMINDER_SEND_AT', '08:00'),

];
