{{-- Payments received per month (payments.view), in the Settings currency. --}}
@php
    $payments = $overview['payments'];
    $months = $payments['by_month'];
    $values = array_column($months, 'amount');
    $highest = array_search(max($values), $values, true);
    $rows = collect($months)->map(fn ($m, $i) => [
        'label' => $m['month']->format('M'),
        'long' => $m['month']->format('M Y'),
        'value' => $m['amount'],
        'note' => $i === count($months) - 1 ? 'to date' : null,
        'labelled' => $i === $highest || $i === count($months) - 1,
    ])->all();
@endphp
<section x-data="{ table: false }" class="{{ $card }} {{ $fill }}" aria-labelledby="payments-heading">
    <div class="flex items-baseline gap-2">
        <h2 id="payments-heading" class="text-sm font-semibold">Payments received</h2>
        <button type="button" class="{{ $toggle }}" aria-pressed="false" :aria-pressed="table.toString()" :class="table && 'bg-gray-50 text-gray-900'" @click="table = ! table">Table</button>
        <a href="{{ route('reports.show', 'payments') }}" class="{{ $link }} ml-2">Payments report</a>
    </div>
    <p class="mt-0.5 text-[13px] text-gray-600">Last 12 months, {{ $payments['currency'] }} · {{ number_format(array_sum($values), 2) }} in total</p>
    @include('dashboard.column-chart', ['rows' => $rows, 'currency' => $payments['currency'], 'height' => 210, 'caption' => 'Payments received per month, last 12 months, in ' . $payments['currency']])
    @if($payments['other_currencies'])
        <p class="mt-2 text-xs text-gray-600">Payments in {{ implode(', ', $payments['other_currencies']) }} are not in this chart; the payments report lists them.</p>
    @endif
</section>
