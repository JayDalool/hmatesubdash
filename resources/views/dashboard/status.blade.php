{{-- Subscriptions by calculated status, one shared scale. --}}
@php
    $rows = collect($statuses)->map(fn ($s, $key) => [
        'name' => $s[0],
        'badge' => $s[1],
        'value' => $byStatus[$key] ?? 0,
        'display' => number_format($byStatus[$key] ?? 0),
        'tip' => $s[0] . (array_sum($byStatus) ? ' · ' . round(($byStatus[$key] ?? 0) / array_sum($byStatus) * 100) . '% of ' . array_sum($byStatus) . ' subscriptions' : ''),
        'bar' => $tones[$s[1]]['dot'] . ' hover:brightness-110 focus:brightness-110',
    ])->values()->all();
@endphp
<section class="{{ $card }} {{ $fill }}" aria-labelledby="status-heading">
    <div class="flex items-baseline gap-2">
        <h2 id="status-heading" class="text-sm font-semibold">Subscriptions by status</h2>
        <a href="{{ route('licenses.index') }}" class="{{ $link }} ml-auto">Licenses</a>
    </div>
    <p class="mb-3 mt-0.5 text-[13px] text-gray-600">{{ $productName ?? 'All products' }}</p>
    @include('dashboard.bar-list', ['rows' => $rows])
    <div class="mt-3 flex justify-between border-t border-black/[.08] pt-2.5 text-[13px] text-gray-600"><span>Total</span><span class="tabular-nums">{{ array_sum($byStatus) }}</span></div>
</section>
