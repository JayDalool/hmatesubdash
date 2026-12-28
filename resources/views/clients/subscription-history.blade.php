@php
    $now = \Carbon\Carbon::now();

    $getStatusData = function ($isSuspended, $endDate) use ($now) {
        $end = $endDate ? \Carbon\Carbon::parse($endDate) : null;

        if ($isSuspended) {
            return ['Suspended', 'bg-blue-100 text-blue-700'];
        }

        if (!$end || $now->gt($end)) {
            return ['Expired', 'bg-rose-100 text-rose-700'];
        }

        if ($now->diffInDays($end, false) <= 90) {
            return ['Expiring', 'bg-amber-100 text-amber-700'];
        }

        return ['Active', 'bg-emerald-100 text-emerald-700'];
    };

    [$clientStatusText, $clientStatusClass] = $getStatusData($client->is_suspended, $client->subscription_end_date);

    $historyRows = collect();

    foreach ($client->subscriptionHistories as $history) {
        $historyRows->push([
            'changed_at' => $history->changed_at,
            'type' => 'Client',
            'entity_name' => $client->name,
            'plan_name' => $history->plan_name,
            'discount_percent' => $history->discount_percent,
            'old_price' => $history->old_price,
            'new_price' => $history->new_price,
            'start_date' => $history->start_date,
            'end_date' => $history->end_date,
            'note' => $history->note,
            'changed_by' => $history->user?->name,
        ]);
    }

    foreach ($client->branches as $branch) {
        foreach ($branch->subscriptionHistories as $history) {
            $historyRows->push([
                'changed_at' => $history->changed_at,
                'type' => 'Branch',
                'entity_name' => $branch->name,
                'plan_name' => $history->plan_name,
                'discount_percent' => $history->discount_percent,
                'old_price' => $history->old_price,
                'new_price' => $history->new_price,
                'start_date' => $history->start_date,
                'end_date' => $history->end_date,
                'note' => $history->note,
                'changed_by' => $history->user?->name,
            ]);
        }
    }

    $historyRows = $historyRows->sortByDesc('changed_at');
@endphp

<div class="space-y-6">
    <div>
        <h4 class="text-xl font-semibold text-slate-900">Current Live Subscriptions</h4>
        <p class="text-sm text-slate-500">This section shows active, expiring, expired, and suspended subscriptions, even if they are current.</p>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 space-y-4">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="text-xs uppercase tracking-wide text-slate-500">Client</p>
                    <h5 class="text-lg font-semibold text-slate-900">{{ $client->name }}</h5>
                </div>
                <span class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $clientStatusClass }}">
                    {{ $clientStatusText }}
                </span>
            </div>

            <div class="grid grid-cols-2 gap-4 text-sm">
                <div>
                    <p class="text-slate-500">Plan</p>
                    <p class="font-medium text-slate-900">{{ $client->subscriptionPlan?->name ?? 'N/A' }}</p>
                </div>
                <div>
                    <p class="text-slate-500">Term</p>
                    <p class="font-medium text-slate-900">{{ ucfirst($client->term ?? 'monthly') }}</p>
                </div>
                <div>
                    <p class="text-slate-500">Start Date</p>
                    <p class="font-medium text-slate-900">{{ $client->subscription_start_date ?? 'N/A' }}</p>
                </div>
                <div>
                    <p class="text-slate-500">End Date</p>
                    <p class="font-medium text-slate-900">{{ $client->subscription_end_date ?? 'N/A' }}</p>
                </div>
                <div>
                    <p class="text-slate-500">Price</p>
                    <p class="font-medium text-slate-900">${{ number_format((float) $client->price_per_month, 2) }}</p>
                </div>
                <div>
                    <p class="text-slate-500">Discount</p>
                    <p class="font-medium text-slate-900">{{ $client->discount_percent ?? 0 }}%</p>
                </div>
            </div>
        </div>

        @foreach($client->branches as $branch)
            @php
                [$branchStatusText, $branchStatusClass] = $getStatusData($branch->is_suspended, $branch->subscription_end_date);
            @endphp

            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs uppercase tracking-wide text-slate-500">Branch</p>
                        <h5 class="text-lg font-semibold text-slate-900">{{ $branch->name }}</h5>
                    </div>
                    <span class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $branchStatusClass }}">
                        {{ $branchStatusText }}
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
        @endforeach
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
            <div>
                <h5 class="text-lg font-semibold text-slate-900">Subscription Change History</h5>
                <p class="text-sm text-slate-500">Historical plan and price updates for the client and its branches.</p>
            </div>
            {{-- Manual price changes are kept in a separate log (subscription_price_histories). --}}
            <a href="{{ route('subscription-history.index', $client) }}" class="btn-secondary btn-sm whitespace-nowrap">
                Price History
            </a>
        </div>

        @if($historyRows->count())
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 border-b border-slate-200">
                        <tr class="text-left text-slate-600">
                            <th class="px-5 py-3 font-semibold">Changed</th>
                            <th class="px-5 py-3 font-semibold">Type</th>
                            <th class="px-5 py-3 font-semibold">Entity</th>
                            <th class="px-5 py-3 font-semibold">Plan</th>
                            <th class="px-5 py-3 font-semibold">Start</th>
                            <th class="px-5 py-3 font-semibold">End</th>
                            <th class="px-5 py-3 font-semibold">Discount</th>
                            <th class="px-5 py-3 font-semibold">Old Price</th>
                            <th class="px-5 py-3 font-semibold">New Price</th>
                            <th class="px-5 py-3 font-semibold">Changed By</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($historyRows as $row)
                            <tr class="border-b border-slate-100">
                                <td class="px-5 py-3 text-slate-600">{{ $row['changed_at'] ?? '—' }}</td>
                                <td class="px-5 py-3 text-slate-600">{{ $row['type'] }}</td>
                                <td class="px-5 py-3 font-medium text-slate-900">{{ $row['entity_name'] }}</td>
                                <td class="px-5 py-3 text-slate-600">{{ $row['plan_name'] ?? 'N/A' }}</td>
                                <td class="px-5 py-3 text-slate-600">{{ $row['start_date'] ?? '—' }}</td>
                                <td class="px-5 py-3 text-slate-600">{{ $row['end_date'] ?? '—' }}</td>
                                <td class="px-5 py-3 text-slate-600">{{ $row['discount_percent'] ?? 0 }}%</td>
                                <td class="px-5 py-3 text-slate-600">${{ number_format((float) $row['old_price'], 2) }}</td>
                                <td class="px-5 py-3 text-slate-600">${{ number_format((float) $row['new_price'], 2) }}</td>
                                <td class="px-5 py-3 text-slate-600">{{ $row['changed_by'] ?? 'System' }}</td>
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
