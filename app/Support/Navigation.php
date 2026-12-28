<?php

namespace App\Support;

// The menu, shared by the sidebar (wide screens) and the top bar's menu (narrow screens), so
// both always list the same pages for the same permissions.
class Navigation
{
    // Label, route, the route names that mark it as the current page, and the permission that
    // shows it: clients.view for the read-only pages, null for anyone signed in.
    private const ITEMS = [
        ['Dashboard', 'dashboard', ['dashboard'], 'clients.view'],
        ['Clients', 'clients.index', ['clients.*', 'branches.*'], 'clients.view'],
        ['Products', 'products.index', ['products.*'], 'clients.view'],
        ['Licenses', 'licenses.index', ['licenses.*'], 'clients.view'],
        ['Quotations', 'quotations.index', ['quotations.*'], 'commercial.view'],
        ['Contracts', 'contracts.index', ['contracts.*'], 'commercial.view'],
        ['Tickets', 'tickets.index', ['tickets.*'], 'tickets.view'],
        ['Installations', 'installations.index', ['installations.*'], 'installations.manage'],
        ['Leads', 'leads.index', ['leads.*'], 'leads.view'],
        ['Backups', 'backups.index', ['backups.*'], 'backups.view'],
        ['Live Access', 'access.index', ['access.*'], 'access.view'],
        ['Credential Vault', 'vault.index', ['vault.*'], 'credentials.view'],
        ['Expiry Alerts', 'expiry-alerts.index', ['expiry-alerts.*'], 'clients.view'],
        ['Reports', 'reports.index', ['reports.*'], null],
        ['Users', 'users.index', ['users.*'], 'users.manage'],
        ['Settings', 'settings.edit', ['settings.*'], 'settings.manage'],
        ['Profile', 'profile.edit', ['profile.edit'], null],
    ];

    /** @return list<array{label: string, route: string, active: bool}> */
    public static function items(): array
    {
        $user = auth()->user();

        return collect(self::ITEMS)
            ->filter(fn (array $item) => $item[3] === null || $user?->can($item[3]))
            ->map(fn (array $item) => [
                'label' => $item[0],
                'route' => $item[1],
                'active' => request()->routeIs(...$item[2]),
            ])
            ->values()
            ->all();
    }
}
