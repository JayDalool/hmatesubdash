@php
    $currentRoute = Route::currentRouteName();

    $navItems = [
        [
            'label' => 'Dashboard',
            'route' => 'dashboard',
            'active' => $currentRoute === 'dashboard',
        ],
        [
            'label' => 'Clients',
            'route' => 'clients.index',
            'active' => str_starts_with($currentRoute, 'clients.') || str_starts_with($currentRoute, 'branches.'),
        ],
        [
            'label' => 'Products',
            'route' => 'products.index',
            'active' => str_starts_with($currentRoute, 'products.'),
        ],
        [
            'label' => 'Licenses',
            'route' => 'licenses.index',
            'active' => str_starts_with($currentRoute, 'licenses.'),
        ],
        [
            'label' => 'Quotations',
            'route' => 'quotations.index',
            'active' => str_starts_with($currentRoute, 'quotations.'),
            'can' => 'commercial.view',
        ],
        [
            'label' => 'Contracts',
            'route' => 'contracts.index',
            'active' => str_starts_with($currentRoute, 'contracts.'),
            'can' => 'commercial.view',
        ],
        [
            'label' => 'Tickets',
            'route' => 'tickets.index',
            'active' => str_starts_with($currentRoute, 'tickets.'),
            'can' => 'tickets.view',
        ],
        [
            'label' => 'Installations',
            'route' => 'installations.index',
            'active' => str_starts_with($currentRoute, 'installations.'),
            'can' => 'installations.manage',
        ],
        [
            'label' => 'Leads',
            'route' => 'leads.index',
            'active' => str_starts_with($currentRoute, 'leads.'),
            'can' => 'leads.view',
        ],
        [
            'label' => 'Backups',
            'route' => 'backups.index',
            'active' => str_starts_with($currentRoute, 'backups.'),
            'can' => 'backups.view',
        ],
        [
            'label' => 'Live Access',
            'route' => 'access.index',
            'active' => str_starts_with($currentRoute, 'access.'),
            'can' => 'access.view',
        ],
        [
            'label' => 'Credential Vault',
            'route' => 'vault.index',
            'active' => str_starts_with($currentRoute, 'vault.'),
            'can' => 'credentials.view',
        ],
        [
            'label' => 'Expiry Alerts',
            'route' => 'expiry-alerts.index',
            'active' => str_starts_with($currentRoute, 'expiry-alerts.'),
        ],
        [
            'label' => 'Reports',
            'route' => 'reports.index',
            'active' => str_starts_with($currentRoute, 'reports.'),
            'can' => null,
        ],
        [
            'label' => 'Users',
            'route' => 'users.index',
            'active' => str_starts_with($currentRoute, 'users.'),
            'can' => 'users.manage',
        ],
        [
            'label' => 'Settings',
            'route' => 'settings.edit',
            'active' => str_starts_with($currentRoute, 'settings.'),
            'can' => 'settings.manage',
        ],
        [
            'label' => 'Profile',
            'route' => 'profile.edit',
            'active' => $currentRoute === 'profile.edit',
            'can' => null,
        ],
    ];

    // Links without a 'can' key are the read-only pages.
    $navItems = array_filter($navItems, function ($item) {
        $permission = array_key_exists('can', $item) ? $item['can'] : 'clients.view';

        return $permission === null || auth()->user()->can($permission);
    });
@endphp

<aside class="hidden lg:flex lg:w-72 lg:flex-col border-r border-slate-200 bg-white/80 backdrop-blur">
    <div class="px-6 py-6 border-b border-slate-200">
        <a href="{{ route('dashboard') }}" class="block">
            <h2 class="text-2xl font-black tracking-tight text-slate-900">HMATE Portal</h2>
            <p class="mt-1 text-sm text-slate-500">Subscriptions & client operations</p>
        </a>
    </div>

    <form method="GET" action="{{ route('search') }}" class="px-4 pt-4" role="search">
        <input type="search" name="q" value="{{ request()->routeIs('search') ? request('q') : '' }}" placeholder="Search HUB…" class="input" aria-label="Search HUB">
    </form>
    <nav class="flex-1 px-4 py-6 space-y-2">
        @foreach($navItems as $item)
            <a
                href="{{ route($item['route']) }}"
                class="flex items-center justify-between rounded-2xl px-4 py-3 text-sm font-semibold transition
                    {{ $item['active']
                        ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-200'
                        : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                    }}"
            >
                <span>{{ $item['label'] }}</span>
            </a>
        @endforeach
    </nav>
</aside>
