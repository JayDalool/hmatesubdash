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
        'leads.view' => 'View potential customers and the sales pipeline',
        'leads.edit' => 'Add and change leads, record follow-ups, convert won leads',
        'tickets.view' => 'View support tickets',
        'tickets.edit' => 'Reply to, assign, prioritise, escalate and close tickets',
        'installations.manage' => 'Manage H-Mate installations, their API keys and webhooks',
        'credentials.view' => 'View customer database details and the credential list (secrets masked)',
        'credentials.edit' => 'Add and change customer database details and stored credentials',
        'vault.reveal' => 'Reveal stored passwords and keys (each reveal is logged)',
        'backups.view' => 'View backup status and follow-ups',
        'backups.edit' => 'Record backup results, change backup details and follow-ups',
        'access.view' => 'View live-access requests and their audit trail',
        'access.request' => 'Request access to a live customer environment',
        'access.approve' => 'Approve, reject and revoke live-access requests (senior administrators)',
        'history.delete' => 'Delete subscription price history entries',
        'users.manage' => 'Manage users, roles and permissions',
        'settings.manage' => 'Change settings: notification emails, reminder days, currency',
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
                'leads.view',
                'leads.edit',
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
                'vault.reveal',
                'backups.view',
                'backups.edit',
                'access.view',
                'access.request',
            ],
        ],
        'support' => [
            'label' => 'Support (tickets)',
            'permissions' => [
                'clients.view',
                'tickets.view',
                'tickets.edit',
                'backups.view',
                'access.view',
                'access.request',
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
