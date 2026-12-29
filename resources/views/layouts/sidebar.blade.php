{{-- The menu: fixed on wide screens, a drawer on narrow ones, opened from the top bar (`menu` is on the layout).
     A closed drawer is invisible, not just off-screen, so its links are out of the tab order. It is invisible in
     the markup too, so that holds before Alpine starts or without JavaScript; opening removes the class. --}}
<aside id="app-menu" aria-label="Main menu"
       class="fixed inset-y-0 left-0 z-50 w-64 -translate-x-full overflow-y-auto border-r border-slate-200 bg-white px-3 py-4 transition-[transform,visibility] duration-200 max-lg:invisible lg:sticky lg:top-0 lg:z-auto lg:h-screen lg:w-auto lg:translate-x-0"
       :class="{ 'translate-x-0 max-lg:shadow-xl': menu, 'max-lg:invisible': ! menu }">
    <div class="mb-4 flex items-center justify-between px-2">
        <a href="{{ route(\App\Support\Navigation::home() ?? 'profile.edit') }}" class="flex items-center gap-2.5 text-base font-semibold text-slate-900">
            <span class="grid h-7 w-7 place-items-center rounded-md bg-blue-600 text-xs font-bold text-white" aria-hidden="true">JC</span>
            JCT HUB
        </a>
        <button type="button" class="rounded-md p-1.5 text-slate-500 hover:bg-slate-100 lg:hidden" x-ref="menuClose" @click="menu = false; $refs.menuButton.focus()" aria-label="Close menu">
            <x-heroicon-o-x-mark class="h-5 w-5" />
        </button>
    </div>

    <nav class="space-y-4">
        @foreach(\App\Support\Navigation::groups() as $group => $items)
            <div>
                <p class="mb-1 px-2 text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ $group }}</p>
                @foreach($items as $item)
                    <a href="{{ route($item['route']) }}"
                       class="flex items-center gap-2.5 rounded-md px-2 py-1.5 text-sm font-medium {{ $item['active'] ? 'bg-blue-50 text-blue-700' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}"
                       @if($item['active']) aria-current="page" @endif>
                        <x-dynamic-component :component="'heroicon-o-'.$item['icon']" class="h-[18px] w-[18px] shrink-0" aria-hidden="true" />
                        {{ $item['label'] }}
                    </a>
                @endforeach
            </div>
        @endforeach
    </nav>
</aside>
