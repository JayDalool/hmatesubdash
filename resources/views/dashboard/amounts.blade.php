{{-- A tile's money figure: one amount per currency, so currencies are never added together. --}}
@php
    $totals = $totals ?: [\App\Support\Settings::currency() => 0];
    $many = count($totals) > 1;
@endphp
<div class="mb-1 mt-1.5 flex flex-wrap items-baseline gap-x-3 font-semibold leading-tight tracking-tight tabular-nums {{ $many ? 'text-xl' : 'text-[28px]' }}">
    @foreach($totals as $code => $amount)
        <span class="whitespace-nowrap">{{ number_format($amount, 2) }}<span class="ml-1 text-sm font-medium tracking-normal text-gray-600">{{ $code }}</span></span>
    @endforeach
</div>
