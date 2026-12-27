<?php

/*
| Permissions are checked on the server through Laravel gates (see
| AppServiceProvider). A role is a named bundle of permissions; an admin can
| grant or revoke single permissions for one user on top of the role.
*/

return [

    'permissions' => [
        'clients.view' => 'View clients, branches, contacts, licenses and subscriptions',
        'clients.edit' => 'Create and edit clients, branches, contacts and comments',
        'clients.delete' => 'Delete clients and branches',
        'subscriptions.edit' => 'Change subscriptions, renewals, licenses and prices',
        'payments.view' => 'View payments and payment totals',
        'payments.edit' => 'Add, edit and delete payments',
        'commercial.view' => 'View quotations, contracts, payment schedules and balances',
        'commercial.edit' => 'Create and change quotations, contracts, payment schedules and attachments',
        'products.manage' => 'Add and edit products',
        'tickets.view' => 'View support tickets',
        'tickets.edit' => 'Reply to, assign, prioritise, escalate and close tickets',
        'installations.manage' => 'Manage H-Mate installations, their API keys and webhooks',
        'credentials.view' => 'View customer database details',
        'credentials.edit' => 'Add and change customer database details',
        'history.delete' => 'Delete subscription price history entries',
        'users.manage' => 'Manage users, roles and permissions',
    ],

    'roles' => [
        'admin' => [
            'label' => 'Admin',
            'permissions' => ['*'],
        ],
        'staff' => [
            'label' => 'Staff (subscriptions and payments)',
            'permissions' => [
                'clients.view',
                'clients.edit',
                'subscriptions.edit',
                'payments.view',
                'payments.edit',
                'commercial.view',
                'commercial.edit',
                'tickets.view',
            ],
        ],
        'technical' => [
            'label' => 'Technical',
            'permissions' => [
                'clients.view',
                'credentials.view',
                'credentials.edit',
                'tickets.view',
                'tickets.edit',
                'installations.manage',
            ],
        ],
        'support' => [
            'label' => 'Support (tickets)',
            'permissions' => [
                'clients.view',
                'tickets.view',
                'tickets.edit',
            ],
        ],
        'viewer' => [
            'label' => 'Viewer (read only)',
            'permissions' => [
                'clients.view',
            ],
        ],
        // Keeps the account and its history (notes cascade on user delete) but blocks login.
        'disabled' => [
            'label' => 'Disabled (cannot log in)',
            'permissions' => [],
        ],
    ],

    'default_role' => 'viewer',

];
