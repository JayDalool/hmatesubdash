{{-- A client's manual price changes (SubscriptionPriceHistoryController). Adding one needs subscriptions.edit,
     deleting one history.delete. --}}
<x-app-layout>
    @php
        $canDelete = auth()->user()->can('history.delete');
        $count = $history->count();
        $fields = ['branch_id' => 'Branch', 'new_price' => 'New price', 'reason' => 'Reason'];
        $phoneLabel = 'text-gray-400 sm:hidden';
    @endphp

    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        {{-- The form shows its own errors (x-form.errors and the fields). --}}
        <x-flash :with-errors="false" />

        <div>
            <nav aria-label="Breadcrumb" class="mb-1.5 text-[13px] text-gray-600">
                <a href="{{ route('clients.index') }}" class="rounded-sm hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">Clients</a> /
                <a href="{{ route('clients.show', $client) }}" class="rounded-sm hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">{{ $client->name }}</a> /
                <span aria-current="page">Price history</span>
            </nav>
            <x-list.header title="Subscription price history" :count="$count . ' ' . Str::plural('price change', $count) . ' for ' . $client->name" />
        </div>

        @can('subscriptions.edit')
            <div class="max-w-[760px] space-y-4">
                <x-form.errors subject="price change" :fields="$fields" />

                <form action="{{ route('subscription-history.store', $client) }}" method="POST" class="rounded-[10px] border border-black/[.08] bg-white">
                    @csrf

                    <x-form.section title="Add a price change" description="Sets a new price on the current subscription of the client, or of the branch chosen, and logs the old and new price below.">
                        <x-form.field name="branch_id" label="Branch" optional>
                            <x-form.select>
                                <option value="">Main client</option>
                                @foreach($client->branches as $b)
                                    <option value="{{ $b->id }}" {{ old('branch_id') == $b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                                @endforeach
                            </x-form.select>
                        </x-form.field>

                        <x-form.field name="new_price" label="New price">
                            <x-form.input type="number" step="0.01" min="0" max="99999999.99" required :value="old('new_price')" placeholder="e.g. 99.99" />
                        </x-form.field>

                        <x-form.field name="reason" label="Reason" optional full>
                            <x-form.textarea rows="2" :value="old('reason')" placeholder="Why the price changed" />
                        </x-form.field>
                    </x-form.section>

                    <x-form.footer :cancel="route('clients.show', $client)" submit="Save change" />
                </form>
            </div>
        @endcan

        <section class="space-y-3" aria-labelledby="change-log-heading">
            <h2 id="change-log-heading" class="text-sm font-semibold">Change log</h2>

            <x-list.table :caption="'Price changes for ' . $client->name">
                <x-slot:head>
                    <th scope="col">Branch</th>
                    <th scope="col" class="!text-right">Old price</th>
                    <th scope="col" class="!text-right">New price</th>
                    <th scope="col">Reason</th>
                    <th scope="col">Changed at</th>
                    @if($canDelete)
                        <th scope="col"><span class="sr-only">Actions</span></th>
                    @endif
                </x-slot:head>

                @forelse($history as $entry)
                    @php $changedAt = \Carbon\Carbon::parse($entry->changed_at)->format('j M Y H:i'); @endphp
                    <tr>
                        <td data-cell="main" class="font-medium">{{ $entry->branch_id ? ($entry->branch->name ?? '—') : 'Main' }}</td>
                        <td class="text-right tabular-nums"><span class="{{ $phoneLabel }}">Was</span> {{ \App\Support\Money::price($entry->old_price) }}</td>
                        <td data-cell="status" class="text-right font-medium tabular-nums max-sm:!text-[13px] max-sm:!text-gray-900">{{ \App\Support\Money::price($entry->new_price) }}</td>
                        <td @class(['min-w-[200px] !whitespace-normal text-gray-600', 'max-sm:!hidden' => ! $entry->reason])>{{ $entry->reason ?? '—' }}</td>
                        <td class="tabular-nums text-gray-600">{{ $changedAt }}</td>
                        @if($canDelete)
                            <td class="text-right">
                                <form method="POST" action="{{ route('subscription-history.destroy', [$client, $entry]) }}"
                                      onsubmit="return confirm('Delete this price change? The current price is not changed.')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded-sm text-[13px] text-[#a32222] hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 max-sm:text-xs">Delete<span class="sr-only">: price change of {{ $changedAt }}</span></button>
                                </form>
                            </td>
                        @endif
                    </tr>
                @empty
                    <x-list.empty :colspan="$canDelete ? 6 : 5">No changes recorded yet.</x-list.empty>
                @endforelse
            </x-list.table>
        </section>
    </div>
</x-app-layout>
