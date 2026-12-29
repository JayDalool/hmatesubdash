{{-- Subscription value due per month by current end date, and the next few renewals. --}}
@php
    $currency = \App\Support\Settings::currency();
    $months = $overview['subscriptions']['renewal_months'];
    $rows = collect($months)->map(fn ($m, $i) => [
        'label' => $m['month']->format('M'),
        'long' => $m['month']->format('M Y'),
        'value' => $m['value'],
        'count' => $m['subscriptions'],
        'note' => ($i === 0 ? 'from today, ' : '') . $m['subscriptions'] . ' ' . Str::plural('subscription', $m['subscriptions']),
        'labelled' => true,
    ])->all();
    $terms = ['monthly' => 'Monthly', 'annual' => 'Annual'];
@endphp
<section x-data="{ table: false }" class="{{ $card }} {{ $fill }}" aria-labelledby="renewals-heading">
    <div class="flex items-baseline gap-2">
        <h2 id="renewals-heading" class="text-sm font-semibold">Renewals due</h2>
        <button type="button" class="{{ $toggle }}" aria-pressed="false" :aria-pressed="table.toString()" :class="table && 'bg-gray-50 text-gray-900'" @click="table = ! table">Table</button>
        <a href="{{ route('reports.show', 'renewals') }}" class="{{ $link }} ml-2">Renewals report</a>
    </div>
    <p class="mt-0.5 text-[13px] text-gray-600">Next 6 months, by current end date · {{ $currency }} at current price</p>
    @include('dashboard.column-chart', ['rows' => $rows, 'currency' => $currency, 'height' => 150, 'countLabel' => 'Subscriptions', 'caption' => 'Subscription value due for renewal per month, next 6 months, in ' . $currency])
    @if($overview['subscriptions']['renewals']->isNotEmpty())
        <ul class="mt-3">
            @foreach($overview['subscriptions']['renewals'] as $sub)
                <li class="flex items-center gap-2.5 border-t border-black/[.08] py-[7px] text-[13px]">
                    <span class="w-[52px] shrink-0 tabular-nums text-gray-600">{{ $sub->end_date->format('j M') }}</span>
                    <a href="{{ route('clients.show', $sub->client_id) }}" class="min-w-0 flex-1 truncate text-gray-900 hover:underline">{{ $sub->client?->name }}{{ $sub->branch ? ' · ' . $sub->branch->name : '' }}</a>
                    @if($sub->calculated_status === 'expiring')
                        @include('dashboard.badge', ['tone' => 'warning', 'text' => 'Expiring'])
                    @else
                        @include('dashboard.badge', ['tone' => 'good', 'text' => $terms[$sub->term] ?? 'Active'])
                    @endif
                    <span class="tabular-nums">{{ number_format((float) $sub->price, 2) }}</span>
                </li>
            @endforeach
        </ul>
    @else
        <p class="mt-3 text-[13px] text-gray-600">No renewals due in the next 6 months.</p>
    @endif
</section>
