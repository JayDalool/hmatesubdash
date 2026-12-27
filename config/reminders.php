<?php

return [

    // Days before a subscription ends on which the client is emailed. Each one is sent once.
    // If a day is missed (server down, subscription added late), the nearest one still ahead
    // is sent instead, so a subscription added 2 days before its end gets the 3-day email.
    'days_before_end' => array_map('intval', explode(',', env('REMINDER_DAYS_BEFORE_END', '30,14,3'))),

    // Optional address that gets a copy of every reminder sent, e.g. JCT's accounts inbox.
    'copy_to' => env('REMINDER_COPY_TO'),

    // Time of day (server time) the scheduler sends reminders.
    'send_at' => env('REMINDER_SEND_AT', '08:00'),

];
