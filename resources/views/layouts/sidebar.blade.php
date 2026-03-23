{{-- resources/views/layouts/sidebar.blade.php --}}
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
            'route' => null,
            'active' => false,
            'disabled' => true,
        ],
        [
            'label' => 'Expiry Alerts',
            'route' => null,
            'active' => false,
            'disabled' => true,
        ],
        [
            'label' => 'Profile',
            'route' => 'profile.edit',
            'active' => $currentRoute === 'profile.edit',
        ],
        [
            'label' => 'Licenses',
            'route' => 'licenses.index',
            'active' => str_starts_with($currentRoute, 'licenses.'),
        ],
    ];
@endphp

<aside class="w-64 shrink-0 bg-slate-900 text-white min-h-screen px-5 py-6 shadow-xl">
    <div class="mb-8">
        <div class="flex items-center gap-3">
            <div class="h-10 w-10 rounded-2xl bg-indigo-600 flex items-center justify-center text-sm font-bold shadow-md">
                HM
            </div>
            <div>
                <h2 class="text-lg font-bold leading-tight">Subscription Portal</h2>
                <p class="text-xs text-slate-400">Admin Control Center</p>
            </div>
        </div>
    </div>

    <nav class="space-y-2">
        @foreach($navItems as $item)
            @if(!empty($item['disabled']))
                <div class="flex items-center justify-between rounded-xl px-3 py-2.5 text-sm text-slate-400 bg-slate-800/60 cursor-not-allowed">
                    <span>{{ $item['label'] }}</span>
                    <span class="text-[10px] uppercase tracking-wide bg-slate-700 text-slate-300 px-2 py-0.5 rounded-full">Soon</span>
                </div>
            @else
                <a
                    href="{{ route($item['route']) }}"
                    class="block rounded-xl px-3 py-2.5 text-sm font-medium transition
                        {{ $item['active']
                            ? 'bg-indigo-600 text-white shadow-md'
                            : 'text-slate-300 hover:bg-slate-800 hover:text-white'
                        }}"
                >
                    {{ $item['label'] }}
                </a>
            @endif
        @endforeach
    </nav>
</aside>
