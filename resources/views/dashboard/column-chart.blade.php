{{--
    One-series column chart, drawn on the server. The card around it holds x-data="{ table: false }"
    and the Table button; the table shows the same numbers for anyone who does not hover.
    $rows: [['label' => 'Jan', 'long' => 'Jan 2026', 'value' => 1.0, 'note' => ?string, 'labelled' => bool, 'count' => ?int]]
    $currency, $caption, $height (px), $countLabel (column title when rows have a count)
--}}
@use('App\Support\Chart')
@php
    [$step, $top] = Chart::axis(max(array_column($rows, 'value') ?: [0]));
    $thin = count($rows) > 6; // every other month label on narrow screens
    $last = count($rows) - 1;
@endphp
<div x-show="!table" class="mt-5" role="group" aria-label="{{ $caption }}">
    <div class="flex" style="height: {{ $height }}px">
        <div class="relative w-10 shrink-0 text-[11px] tabular-nums text-gray-600" aria-hidden="true">
            @for($i = 0; $i <= Chart::TICKS; $i++)
                @if($i === 0 || $step > 0)
                    <span class="absolute right-2 translate-y-1/2" style="bottom: {{ $i * 100 / Chart::TICKS }}%">{{ Chart::compact($step * $i) }}</span>
                @endif
            @endfor
        </div>
        <div class="relative min-w-0 flex-1">
            @for($i = 0; $i <= Chart::TICKS; $i++)
                <div class="absolute inset-x-0 border-t {{ $i === 0 ? 'border-[#c2c2c2]' : 'border-[#ececec]' }}" style="bottom: {{ $i * 100 / Chart::TICKS }}%" aria-hidden="true"></div>
            @endfor
            <div class="absolute inset-0 flex items-end">
                @foreach($rows as $i => $row)
                    @php
                        $pct = Chart::percent($row['value'], $top);
                        $amount = number_format($row['value'], 2) . ' ' . $currency;
                    @endphp
                    <div tabindex="0" aria-label="{{ $row['long'] }}{{ $row['note'] ? ' (' . $row['note'] . ')' : '' }}: {{ $amount }}"
                         class="group relative flex h-full min-w-0 flex-1 flex-col items-center justify-end rounded-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">
                        @if($row['labelled'] && $row['value'] > 0)
                            <span class="mb-1 text-xs font-semibold tabular-nums text-gray-900" aria-hidden="true">{{ Chart::compact($row['value']) }}</span>
                        @endif
                        <div class="w-[56%] max-w-[24px] rounded-t-[4px] bg-[#257de0] group-hover:bg-[#519ced] group-focus:bg-[#519ced] {{ $row['value'] > 0 ? 'min-h-[2px]' : '' }}" style="height: {{ $pct }}%"></div>
                        <div class="pointer-events-none absolute z-10 hidden whitespace-nowrap rounded-lg border border-black/[.14] bg-white px-2.5 py-1.5 text-xs shadow-lg group-hover:block group-focus:block {{ $i < count($rows) / 2 ? 'left-0' : 'right-0' }}"
                             style="bottom: calc({{ $pct }}% + 8px)" aria-hidden="true">
                            <span class="block text-sm font-semibold tabular-nums text-gray-900">{{ $amount }}</span>
                            <span class="text-gray-600">{{ $row['long'] }}{{ $row['note'] ? ' · ' . $row['note'] : '' }}</span>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    <div class="ml-10 mt-1.5 flex text-[11px] text-gray-600" aria-hidden="true">
        @foreach($rows as $i => $row)
            <span class="min-w-0 flex-1 text-center {{ $thin && $i % 2 && $i !== $last ? 'invisible sm:visible' : '' }}">{{ $row['label'] }}</span>
        @endforeach
    </div>
</div>
<table x-show="table" style="display: none" class="mt-3 w-full text-[13px]">
    <caption class="sr-only">{{ $caption }}</caption>
    <thead>
        <tr class="border-b border-black/[.08] text-left text-gray-600">
            <th scope="col" class="py-1.5 pr-2 font-medium">Month</th>
            @isset($countLabel)<th scope="col" class="py-1.5 px-2 text-right font-medium">{{ $countLabel }}</th>@endisset
            <th scope="col" class="py-1.5 pl-2 text-right font-medium">{{ $currency }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach($rows as $row)
            <tr class="border-b border-black/[.08]">
                <td class="py-1.5 pr-2">{{ $row['long'] }}{{ $row['note'] && ! isset($countLabel) ? ' (' . $row['note'] . ')' : '' }}</td>
                @isset($countLabel)<td class="py-1.5 px-2 text-right tabular-nums">{{ $row['count'] }}</td>@endisset
                <td class="py-1.5 pl-2 text-right tabular-nums">{{ number_format($row['value'], 2) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
