<?php

namespace App\Support;

// The menu. The same sidebar is shown on wide screens and opened as a drawer on narrow ones, so
// both always list the same pages for the same permissions.
class Navigation
{
    // The menu in groups. Each item: label, route, the route names that mark it as the current
    // page, the permission that shows it (clients.view for the read-only pages, null for anyone
    // signed in) and its Heroicons outline icon. Profile and logout are
    // in the user menu in the top bar.
    private const GROUPS = [
        'Overview' => [
            ['Dashboard', 'dashboard', ['dashboard'], 'clients.view', 'home'],
            ['Reports', 'reports.index', ['reports.*'], null, 'chart-bar'],
        ],
        'Customers' => [
            ['Clients', 'clients.index', ['clients.*', 'branches.*'], 'clients.view', 'building-office-2'],
            ['Licenses', 'licenses.index', ['licenses.*'], 'clients.view', 'key'],
            ['Expiry Alerts', 'expiry-alerts.index', ['expiry-alerts.*'], 'clients.view', 'bell'],
        ],
        'Sales' => [
            ['Leads', 'leads.index', ['leads.*'], 'leads.view', 'funnel'],
            ['Quotations', 'quotations.index', ['quotations.*'], 'commercial.view', 'document-text'],
            ['Contracts', 'contracts.index', ['contracts.*'], 'commercial.view', 'document-check'],
        ],
        'Support' => [
            ['Tickets', 'tickets.index', ['tickets.*'], 'tickets.view', 'lifebuoy'],
            ['Installations', 'installations.index', ['installations.*'], 'installations.manage', 'server-stack'],
            ['Live Access', 'access.index', ['access.*'], 'access.view', 'computer-desktop'],
        ],
        'Technical' => [
            ['Backups', 'backups.index', ['backups.*'], 'backups.view', 'circle-stack'],
            ['Credential Vault', 'vault.index', ['vault.*'], 'credentials.view', 'lock-closed'],
        ],
        'Admin' => [
            ['Products', 'products.index', ['products.*'], 'clients.view', 'cube'],
            ['Users', 'users.index', ['users.*'], 'users.manage', 'users'],
            ['Settings', 'settings.edit', ['settings.*'], 'settings.manage', 'cog-6-tooth'],
        ],
    ];

    /** @return list<array{label: string, route: string, active: bool, icon: string, group: string}> */
    public static function items(): array
    {
        $user = auth()->user();
        $items = [];

        foreach (self::GROUPS as $group => $groupItems) {
            foreach ($groupItems as [$label, $route, $patterns, $permission, $icon]) {
                if ($permission === null || $user?->can($permission)) {
                    $items[] = ['label' => $label, 'route' => $route, 'active' => request()->routeIs(...$patterns), 'icon' => $icon, 'group' => $group];
                }
            }
        }

        return $items;
    }

    /**
     * Where to land after login: the first page in the menu that needs a permission the user has,
     * so pages open to everyone (Reports) come last; null when the user may open nothing.
     */
    public static function home(): ?string
    {
        $items = collect(self::items());
        $work = collect(self::GROUPS)->flatten(1)->filter(fn (array $item) => $item[3] !== null)->pluck(1);

        return ($items->first(fn (array $item) => $work->contains($item['route'])) ?? $items->first())['route'] ?? null;
    }

    /** The visible items by group, leaving out groups the user has nothing in. */
    public static function groups(): array
    {
        return collect(self::items())->groupBy('group')->map->all()->all();
    }
}
