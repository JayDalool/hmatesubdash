@php($navItems = \App\Support\Navigation::items())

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
