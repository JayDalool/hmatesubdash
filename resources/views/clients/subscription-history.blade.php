{{-- Plan and price changes for the client and its branches, and the renewal reminders sent. On the
     client page's Licenses tab, under the licenses table (which shows the current subscriptions). --}}
@php
    $historyRows = collect();

    foreach ($client->subscriptionHistories as $history) {
        $historyRows->push(['history' => $history, 'covers' => 'Whole client']);
    }
    foreach ($client->branches as $branch) {
        foreach ($branch->subscriptionHistories as $history) {
            $historyRows->push(['history' => $history, 'covers' => $branch->name]);
        }
    }

    $historyRows = $historyRows->sortByDesc(fn ($row) => [$row['history']->changed_at?->getTimestamp() ?? 0, $row['history']->id])->values();
    $reminders = $client->reminderLogs()->with('remindable.product', 'remindable.branch')->limit(20)->get();
    $historyCard = 'min-w-0 rounded-[10px] border border-black/[.08] bg-white px-4 py-4 sm:px-[18px]';
    $historyTable = 'w-full border-collapse text-[13px] [&_td]:whitespace-nowrap [&_td]:border-b [&_td]:border-black/[.08] [&_td]:px-2 [&_td]:py-1.5 [&_th]:whitespace-nowrap [&_th]:border-b [&_th]:border-black/[.08] [&_th]:px-2 [&_th]:py-1.5 [&_th]:text-left [&_th]:font-medium [&_th]:text-gray-600 [&_tbody:last-child>tr:last-child>td]:border-b-0';
@endphp

<section class="{{ $historyCard }}" aria-labelledby="price-history-heading">
    <div class="flex items-baseline gap-2">
        <h2 id="price-history-heading" class="text-sm font-semibold">Price history</h2>
        {{-- Manual price changes are kept in a separate log (subscription_price_histories), on their own page. --}}
        <a href="{{ route('subscription-history.index', $client) }}" class="ml-auto rounded-sm text-[13px] text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">Price changes</a>
    </div>
    <p class="mb-2 mt-0.5 text-[13px] text-gray-600">Plan and price changes for the client and its branches.</p>
    @if($historyRows->isNotEmpty())
        <div class="relative -mx-4 overflow-x-auto px-4 sm:-mx-[18px] sm:px-[18px]">
            <table class="{{ $historyTable }}">
                <thead>
                    <tr><th>Changed</th><th>Covers</th><th>Plan</th><th>Start</th><th>End</th><th class="!text-right">Discount</th><th class="!text-right">Old price</th><th class="!text-right">New price</th><th>By</th></tr>
                </thead>
                <tbody>
                    @foreach($historyRows as $row)
                        @php $history = $row['history']; @endphp
                        <tr>
                            <td>{{ $history->changed_at?->format('j M Y H:i') ?? '—' }}</td>
                            <td>{{ $row['covers'] }}</td>
                            <td>{{ $history->plan_name ?? '—' }}</td>
                            <td>{{ $history->start_date?->format('j M Y') ?? '—' }}</td>
                            <td>{{ $history->end_date?->format('j M Y') ?? '—' }}</td>
                            <td class="text-right tabular-nums">{{ $history->discount_percent ?? 0 }}%</td>
                            <td class="text-right tabular-nums">{{ \App\Support\Money::price($history->old_price) }}</td>
                            <td class="text-right tabular-nums">{{ \App\Support\Money::price($history->new_price) }}</td>
                            <td>{{ $history->user?->name ?? 'System' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="text-[13px] text-gray-600">No plan or price changes recorded.</p>
    @endif
</section>

<section class="{{ $historyCard }}" aria-labelledby="reminders-heading">
    <h2 id="reminders-heading" class="text-sm font-semibold">Reminders sent</h2>
    <p class="mb-2 mt-0.5 text-[13px] text-gray-600">Renewal emails sent to this client's contacts (latest 20).</p>
    @if($reminders->isNotEmpty())
        <div class="relative -mx-4 overflow-x-auto px-4 sm:-mx-[18px] sm:px-[18px]">
            <table class="{{ $historyTable }}">
                <thead><tr><th>Sent</th><th>Subscription</th><th>Reminder</th><th>To</th></tr></thead>
                <tbody>
                    @foreach($reminders as $reminder)
                        <tr>
                            <td>{{ $reminder->sent_at->format('Y-m-d H:i') }}</td>
                            <td>{{ $reminder->remindable?->product?->name ?? 'Deleted subscription' }}{{ $reminder->remindable?->branch ? ' · ' . $reminder->remindable->branch->name : '' }}</td>
                            <td>{{ str_replace(['ends_in_', '_'], ['Ends in ', ' '], $reminder->kind) }} days</td>
                            <td>{{ implode(', ', $reminder->recipients ?? []) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="text-[13px] text-gray-600">No reminders sent yet.</p>
    @endif
</section>
