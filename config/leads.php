<?php

return [

    // Pipeline stages in order. Add or rename here; "won" and "lost" are the closed stages.
    'stages' => [
        'new' => 'New',
        'contacted' => 'Contacted',
        'negotiation' => 'Negotiation',
        'follow_up' => 'Follow-up',
        'won' => 'Won',
        'lost' => 'Lost',
    ],

    'activity_types' => ['note' => 'Note', 'call' => 'Call', 'email' => 'Email', 'meeting' => 'Meeting'],

    'sources' => ['Referral', 'Website', 'Phone', 'Exhibition', 'Existing customer', 'Other'],

];
