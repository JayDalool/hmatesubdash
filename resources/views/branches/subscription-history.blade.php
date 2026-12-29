{{-- The branch's current subscription and its plan and price changes (branch page, Subscription history tab). --}}
@php
    $branchSubscription = $branch->primarySubscription();
    $historyStatus = $branch->subscriptionStatus();
    $historyDl = 'mt-2.5 grid grid-cols-[max-content_minmax(0,1fr)] gap-x-4 gap-y-1.5 text-[13px] sm:grid-cols-[max-content_minmax(0,1fr)_max-content_minmax(0,1fr)]';
    $phoneLabel = 'text-gray-400 sm:hidden';
@endphp

<div class="space-y-4">
    <section class="min-w-0 rounded-[10px] border border-black/[.08] bg-white px-4 py-4 sm:px-[18px]" aria-labelledby="branch-current-subscription-heading">
        <div class="flex flex-wrap items-center gap-2.5">
            <h2 id="branch-current-subscription-heading" class="text-sm font-semibold">Current branch subscription</h2>
            <x-list.badge :status="$historyStatus" :text="\App\Models\ClientProductSubscription::statusLabel($historyStatus)" />
        </div>
        <dl class="{{ $historyDl }}">
            <dt class="text-gray-600">Plan</dt><dd>{{ $branchSubscription?->plan?->name ?? 'N/A' }}</dd>
            <dt class="text-gray-600">Term</dt><dd>{{ ucfirst($branchSubscription?->term ?? 'monthly') }}</dd>
            <dt class="text-gray-600">Start date</dt><dd>{{ $branchSubscription?->start_date?->format('j M Y') ?? 'N/A' }}</dd>
            <dt class="text-gray-600">End date</dt><dd>{{ $branchSubscription?->end_date?->format('j M Y') ?? 'N/A' }}</dd>
            <dt class="text-gray-600">Price</dt><dd class="tabular-nums">{{ \App\Support\Money::price($branchSubscription?->price) }}</dd>
            <dt class="text-gray-600">Discount</dt><dd class="tabular-nums">{{ $branchSubscription?->discount_percent ?? 0 }}%</dd>
        </dl>
    </section>

    <div class="space-y-3">
        <div>
            <h2 class="text-sm font-semibold">Branch subscription history</h2>
            <p class="mt-0.5 text-[13px] text-gray-600">Historical subscription changes for this branch.</p>
        </div>

        <x-list.table :caption="'Subscription history of ' . $branch->name">
            <x-slot:head>
                <th scope="col">Changed</th>
                <th scope="col">Plan</th>
                <th scope="col">Start</th>
                <th scope="col">End</th>
                <th scope="col" class="!text-right">Discount</th>
                <th scope="col" class="!text-right">Old price</th>
                <th scope="col" class="!text-right">New price</th>
            </x-slot:head>

            @forelse($branch->subscriptionHistories->sortByDesc('changed_at') as $history)
                <tr>
                    <td data-cell="main" class="tabular-nums">{{ $history->changed_at?->format('j M Y H:i') ?? '—' }}</td>
                    <td><span class="{{ $phoneLabel }}">Plan</span> {{ $history->plan_name ?? '—' }}</td>
                    <td><span class="{{ $phoneLabel }}">Start</span> {{ $history->start_date?->format('j M Y') ?? '—' }}</td>
                    <td><span class="{{ $phoneLabel }}">End</span> {{ $history->end_date?->format('j M Y') ?? '—' }}</td>
                    <td class="text-right tabular-nums"><span class="{{ $phoneLabel }}">Discount</span> {{ $history->discount_percent ?? 0 }}%</td>
                    <td class="text-right tabular-nums"><span class="{{ $phoneLabel }}">Was</span> {{ \App\Support\Money::price($history->old_price) }}</td>
                    <td data-cell="status" class="text-right tabular-nums max-sm:!text-[13px] max-sm:!text-gray-900">{{ \App\Support\Money::price($history->new_price) }}</td>
                </tr>
            @empty
                <x-list.empty colspan="7">No subscription history available yet.</x-list.empty>
            @endforelse
        </x-list.table>
    </div>
</div>
