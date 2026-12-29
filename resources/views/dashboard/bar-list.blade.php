{{--
    Name, bar and figure per row, every bar on one scale. Each bar shows its value and label on
    hover and keyboard focus.
    $rows: [['name' => 'New', 'badge' => ?tone, 'value' => 1.0, 'display' => '1', 'tip' => 'New tickets', 'bar' => ?colour class]]
--}}
@php $max = max(array_column($rows, 'value') ?: [0]); @endphp
<div class="grid grid-cols-[max-content_minmax(0,1fr)_max-content] items-center gap-x-3 gap-y-2 text-[13px]">
    @foreach($rows as $row)
        <span class="text-gray-900">
            @if($row['badge'] ?? null)
                @include('dashboard.badge', ['tone' => $row['badge'], 'text' => $row['name']])
            @else
                {{ $row['name'] }}
            @endif
        </span>
        <div class="relative flex h-[18px] items-center">
            @if($row['value'] > 0)
                <div tabindex="0" aria-label="{{ $row['tip'] }}: {{ $row['display'] }}"
                     class="peer h-3 rounded-r-[4px] focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:ring-offset-1 {{ $row['bar'] ?? 'bg-[#257de0] hover:bg-[#519ced] focus:bg-[#519ced]' }}"
                     style="width: {{ max(2, round($row['value'] / $max * 100, 2)) }}%"></div>
                <span class="pointer-events-none absolute bottom-full left-0 z-10 mb-1 hidden whitespace-nowrap rounded-lg border border-black/[.14] bg-white px-2.5 py-1.5 text-xs shadow-lg peer-hover:block peer-focus:block" aria-hidden="true">
                    <span class="block text-sm font-semibold tabular-nums text-gray-900">{{ $row['display'] }}</span>
                    <span class="text-gray-600">{{ $row['tip'] }}</span>
                </span>
            @endif
        </div>
        <span class="text-right tabular-nums text-gray-900">{{ $row['display'] }}</span>
    @endforeach
</div>
