{{-- Top bar: menu button (narrow screens), search, and the user menu with profile and logout. --}}
<header class="sticky top-0 z-30 flex h-14 items-center gap-3 border-b border-slate-200 bg-white px-4 sm:px-6">
    <button type="button" class="rounded-md border border-slate-200 p-1.5 text-slate-600 hover:bg-slate-50 lg:hidden"
            x-ref="menuButton" @click="menu = true; $nextTick(() => $refs.menuClose.focus())" aria-controls="app-menu" :aria-expanded="menu.toString()" aria-label="Open menu">
        <x-heroicon-o-bars-3 class="h-5 w-5" />
    </button>

    <form method="GET" action="{{ route('search') }}" role="search" class="min-w-0 max-w-md flex-1">
        <label class="flex h-9 items-center gap-2 rounded-lg border border-slate-200 px-2.5 text-slate-400 focus-within:border-blue-500 focus-within:ring-1 focus-within:ring-blue-500">
            <x-heroicon-o-magnifying-glass class="h-4 w-4 shrink-0" aria-hidden="true" />
            <input type="search" name="q" value="{{ request()->routeIs('search') ? request('q') : '' }}"
                   placeholder="Search clients, licenses, tickets, contracts…" aria-label="Search HUB"
                   class="min-w-0 flex-1 border-0 bg-transparent p-0 text-sm text-slate-900 placeholder:text-slate-400 focus:ring-0">
        </label>
    </form>

    @php($user = auth()->user())
    <div class="relative ml-auto" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
        <button type="button" class="flex items-center gap-2 rounded-lg px-1.5 py-1 text-left hover:bg-slate-50"
                @click="open = ! open" aria-haspopup="true" :aria-expanded="open.toString()" aria-controls="user-menu">
            <span class="grid h-8 w-8 place-items-center rounded-full bg-blue-100 text-xs font-semibold text-blue-700" aria-hidden="true">
                {{ collect(preg_split('/\s+/', trim($user->name)))->filter()->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('') }}
            </span>
            <span class="hidden sm:block">
                <span class="block text-sm font-medium leading-tight text-slate-900">{{ $user->name }}</span>
                <span class="block text-xs leading-tight text-slate-500">{{ $user->roleLabel() }}</span>
            </span>
            <x-heroicon-o-chevron-down class="h-3.5 w-3.5 text-slate-400" aria-hidden="true" />
        </button>
        <div id="user-menu" x-show="open" x-cloak x-transition.opacity
             class="absolute right-0 mt-1 w-48 rounded-lg border border-slate-200 bg-white py-1 shadow-lg">
            <a href="{{ route('profile.edit') }}" class="flex items-center gap-2 px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">
                <x-heroicon-o-user-circle class="h-4 w-4" aria-hidden="true" /> Profile
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-slate-700 hover:bg-slate-50">
                    <x-heroicon-o-arrow-right-start-on-rectangle class="h-4 w-4" aria-hidden="true" /> Log out
                </button>
            </form>
        </div>
    </div>
</header>
