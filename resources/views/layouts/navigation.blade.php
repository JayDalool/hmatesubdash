<nav class="bg-white border-b shadow-sm" x-data="{ open: false }" @keydown.escape.window="open = false">
  <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
    <div class="flex justify-between h-16 items-center">

      <!-- Logo -->
      <a href="{{ route('dashboard') }}" class="text-2xl font-extrabold text-indigo-600 tracking-tight">HMate</a>

      <!-- Right: menu (narrow screens; wide screens have the sidebar) and logout -->
      <div class="flex items-center space-x-4">
        @auth
        <button type="button" class="lg:hidden text-sm font-semibold text-slate-700 hover:text-indigo-600 transition"
                @click="open = ! open" :aria-expanded="open.toString()" aria-controls="mobile-menu">
          <span x-text="open ? 'Close menu' : 'Menu'">Menu</span>
        </button>
        @endauth
        <form method="POST" action="{{ route('logout') }}">
          @csrf
          <button type="submit" class="text-sm text-gray-600 hover:text-red-500 font-medium transition">Logout</button>
        </form>
      </div>
    </div>
  </div>

  @auth
  {{-- Hidden until opened; lg:hidden keeps it off wide screens, where the sidebar shows the same links. --}}
  <div id="mobile-menu" class="hidden lg:hidden border-t border-slate-200 px-4 py-4 space-y-3" :class="{ 'hidden': ! open }">
    <form method="GET" action="{{ route('search') }}" role="search">
      <input type="search" name="q" value="{{ request()->routeIs('search') ? request('q') : '' }}" placeholder="Search HUB…" class="input w-full" aria-label="Search HUB">
    </form>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-1">
      @foreach(\App\Support\Navigation::items() as $item)
        <a href="{{ route($item['route']) }}"
           class="rounded-xl px-3 py-2 text-sm font-semibold {{ $item['active'] ? 'bg-indigo-600 text-white' : 'text-slate-700 hover:bg-slate-100' }}"
           @if($item['active']) aria-current="page" @endif>{{ $item['label'] }}</a>
      @endforeach
    </div>
  </div>
  @endauth
</nav>
