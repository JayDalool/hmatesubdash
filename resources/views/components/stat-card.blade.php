@props(['value', 'label', 'icon', 'color'])

<div class="flex items-center {{ $color }} flex-1 min-w-[160px] rounded-md shadow px-4 py-3 space-x-3">
  <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
    @switch($icon)
      @case('users') <path d="M17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m6-7a4 4 0 11-8 0a4 4 0 018 0z"/> @break
      @case('check-circle') <path d="M9 12l2 2l4 -4m6 2a9 9 0 11-18 0a9 9 0 0118 0z"/> @break
      @case('clock') <path d="M12 8v4l3 3m6 -3a9 9 0 11-18 0a9 9 0 0118 0z"/> @break
      @case('x-circle') <path d="M12 8v4l3 3m6 -3a9 9 0 11-18 0a9 9 0 0118 0z"/> @break
    @endswitch
  </svg>
  <div>
    <h4 class="text-base font-bold">{{ $value }}</h4>
    <p class="text-xs">{{ $label }}</p>
  </div>
</div>
