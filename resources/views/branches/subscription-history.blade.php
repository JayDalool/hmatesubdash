@php
    $now = \Carbon\Carbon::now();
    $end = $branch->subscription_end_date ? \Carbon\Carbon::parse($branch->subscription_end_date) : null;

    if ($branch->is_suspended) {
        $statusText = 'Suspended';
        $statusClass = 'bg-blue-100 text-blue-700';
    } elseif (!$end || $now->gt($end)) {
        $statusText = 'Expired';
        $statusClass = 'bg-rose-100 text-rose-700';
    } elseif ($now->diffInDays($end, false) <= 90) {
        $statusText = 'Expiring';
        $statusClass = 'bg-amber-100 text-amber-700';
    } else {
        $statusText = 'Active';
        $statusClass = 'bg-emerald-100 text-emerald-700';
    }
@endphp

<div class="space-y-6">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 space-y-4">
        <div class="flex items-start justify-between gap-3">
            <div>
                <p class="text-xs uppercase tracking-wide text-slate-500">Current Branch Subscription</p>
                <h5 class="text-lg font-semibold text-slate-900">{{ $branch->name }}</h5>
            </div>

            <span class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $statusClass }}">
                {{ $statusText }}
            </span>
        </div>

        <div class="grid grid-cols-2 gap-4 text-sm">
            <div>
                <p class="text-slate-500">Plan</p>
                <p class="font-medium text-slate-900">{{ $branch->subscriptionPlan?->name ?? 'N/A' }}</p>
            </div>
            <div>
                <p class="text-slate-500">Term</p>
                <p class="font-medium text-slate-900">{{ ucfirst($branch->term ?? 'monthly') }}</p>
            </div>
            <div>
                <p class="text-slate-500">Start Date</p>
                <p class="font-medium text-slate-900">{{ $branch->subscription_start_date ?? 'N/A' }}</p>
            </div>
            <div>
                <p class="text-slate-500">End Date</p>
                <p class="font-medium text-slate-900">{{ $branch->subscription_end_date ?? 'N/A' }}</p>
            </div>
            <div>
                <p class="text-slate-500">Price</p>
                <p class="font-medium text-slate-900">${{ number_format((float) $branch->price_per_month, 2) }}</p>
            </div>
            <div>
                <p class="text-slate-500">Discount</p>
                <p class="font-medium text-slate-900">{{ $branch->discount_percent ?? 0 }}%</p>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200">
            <h5 class="text-lg font-semibold text-slate-900">Branch Subscription History</h5>
            <p class="text-sm text-slate-500">Historical subscription changes for this branch.</p>
        </div>

        @if($branch->subscriptionHistories->count())
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 border-b border-slate-200">
                        <tr class="text-left text-slate-600">
                            <th class="px-5 py-3 font-semibold">Changed</th>
                            <th class="px-5 py-3 font-semibold">Plan</th>
                            <th class="px-5 py-3 font-semibold">Start</th>
                            <th class="px-5 py-3 font-semibold">End</th>
                            <th class="px-5 py-3 font-semibold">Discount</th>
                            <th class="px-5 py-3 font-semibold">Old Price</th>
                            <th class="px-5 py-3 font-semibold">New Price</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($branch->subscriptionHistories->sortByDesc('changed_at') as $history)
                            <tr class="border-b border-slate-100">
                                <td class="px-5 py-3 text-slate-600">{{ $history->changed_at }}</td>
                                <td class="px-5 py-3 text-slate-600">{{ $history->plan_name }}</td>
                                <td class="px-5 py-3 text-slate-600">{{ $history->start_date ?? '—' }}</td>
                                <td class="px-5 py-3 text-slate-600">{{ $history->end_date ?? '—' }}</td>
                                <td class="px-5 py-3 text-slate-600">{{ $history->discount_percent ?? 0 }}%</td>
                                <td class="px-5 py-3 text-slate-600">${{ number_format((float) $history->old_price, 2) }}</td>
                                <td class="px-5 py-3 text-slate-600">${{ number_format((float) $history->new_price, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="px-5 py-8 text-sm text-slate-500">
                No subscription history available yet.
            </div>
        @endif
    </div>
</div>
