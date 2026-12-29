{{-- Expected value of open leads by stage (leads.view), in the Settings currency. --}}
@php
    $leads = $overview['leads'];
    $rows = collect($leads['by_stage'])->map(fn ($s) => [
        'name' => $s['label'],
        'value' => $s['value'],
        'display' => number_format($s['value'], 2),
        'tip' => $s['label'] . ' · ' . $s['leads'] . ' ' . Str::plural('lead', $s['leads']) . ' · ' . $leads['currency'],
    ])->values()->all();
@endphp
<section class="{{ $card }}" aria-labelledby="pipeline-heading">
    <div class="flex items-baseline gap-2">
        <h2 id="pipeline-heading" class="text-sm font-semibold">Sales pipeline</h2>
        <a href="{{ route('leads.index') }}" class="{{ $link }} ml-auto">Leads</a>
    </div>
    <p class="mb-3 mt-0.5 text-[13px] text-gray-600">Expected value by stage, {{ $leads['currency'] }} · {{ $leads['won_this_month'] }} won this month</p>
    @include('dashboard.bar-list', ['rows' => $rows])
    @if($leads['other_currencies'])
        <p class="mt-2 text-xs text-gray-600">Leads in {{ implode(', ', $leads['other_currencies']) }} are only in the total.</p>
    @endif
    <div class="mt-3 flex justify-between gap-3 border-t border-black/[.08] pt-2.5 text-[13px] text-gray-600">
        <span>{{ $leads['open'] }} open {{ Str::plural('lead', $leads['open']) }}</span>
        <span class="text-right tabular-nums">{{ array_keys($leads['value']) === [$leads['currency']] || $leads['value'] === [] ? number_format(array_sum($leads['value']), 2) : \App\Support\Money::formatTotals($leads['value']) }}</span>
    </div>
</section>
