{{-- Every license, the client-wide and the branch ones. Rows from ClientProductSubscriptionController::index. --}}
@use('App\Support\ListPage')
<x-app-layout>
    @php
        $canEdit = auth()->user()->can('subscriptions.edit');
        $currency = \App\Support\Settings::currency();
        $days = fn (int $n) => match (true) { $n === 0 => 'today', $n === 1 => 'in 1 day', $n > 1 => "in {$n} days", $n === -1 => '1 day ago', default => abs($n) . ' days ago' };
        $sub = 'mt-px block text-xs font-normal text-gray-600';
        $link = 'rounded-sm text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600';
        $terms = ['monthly' => 'Monthly', 'annual' => 'Annual'];
        $perTerm = ['monthly' => '/mo', 'annual' => '/yr'];
        $notes = [
            'client' => ['asc' => 'Sorted by client', 'desc' => 'Sorted by client, Z to A'],
            'ends' => ['asc' => 'Soonest end date first', 'desc' => 'Latest end date first'],
            'price' => ['asc' => 'Lowest price first', 'desc' => 'Highest price first'],
        ];
        $total = $views['all'][1];
        $filters = $search !== '' || $product || $term;
        $filtered = $filters || $view !== 'all';
    @endphp

    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        <x-flash />

        <x-list.header title="Licenses" :count="$total . ' ' . Str::plural('license', $total) . ' · ' . $views['renewal'][1] . ' ' . ($views['renewal'][1] === 1 ? 'needs' : 'need') . ' renewal'">
            @if($canEdit)
                <x-slot:actions>
                    <a href="{{ route('licenses.create') }}" class="btn-primary">@include('dashboard.icon', ['name' => 'plus', 'class' => 'h-4 w-4'])Add license</a>
                </x-slot:actions>
            @endif
        </x-list.header>

        <div class="space-y-3">
            <x-list.views :views="$views" :current="$view" label="Licenses by status" />

            <x-list.filters :search="$search" placeholder="Client, product, license key…" label="Search licenses"
                            :clear="$filters ? ListPage::url(['q' => null, 'product' => null, 'term' => null]) : null" :note="$notes[$sorting['column']][$sorting['dir']]">
                <x-list.select name="product" label="Product" any="Any product" :options="$products" :value="$product" />
                <x-list.select name="term" label="Term" any="Any term" :options="$terms" :value="$term" />
            </x-list.filters>

            <x-list.table :rows="$licenses" caption="Licenses">
                <x-slot:head>
                    <x-list.sort column="client" label="Client" :sorting="$sorting" />
                    <th scope="col">Product</th>
                    <th scope="col">Term</th>
                    <x-list.sort column="ends" label="Ends" :sorting="$sorting" />
                    <x-list.sort column="price" label="Price per term" :sorting="$sorting" align="right" />
                    <th scope="col">Status</th>
                    <th scope="col"><span class="sr-only">Action</span></th>
                </x-slot:head>

                @forelse($licenses as $license)
                    @php
                        $status = $license->calculated_status;
                        $name = $license->client?->name . ', ' . $license->product?->name . ($license->branch ? ', ' . $license->branch->name : '');
                        $renew = $canEdit && in_array($status, ['expiring', 'expired'], true);
                    @endphp
                    <tr>
                        <td data-cell="main">
                            <a href="{{ route('clients.show', [$license->client_id, 'tab' => 'licenses']) }}" class="rounded-sm font-medium text-gray-900 hover:text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">{{ $license->client?->name }}</a>
                            <span class="{{ $sub }}">{{ $license->branch?->name ?? 'Whole client' }}</span>
                        </td>
                        <td>{{ $license->product?->name }}{{ $license->plan ? ' · ' . $license->plan->name : '' }}</td>
                        <td class="max-sm:!hidden">{{ $terms[$license->term] ?? '—' }}</td>
                        <td @class(['max-sm:!hidden' => ! $license->end_date])>
                            @if($license->end_date)
                                {{ $license->end_date->format('j M Y') }}
                                <span @class([
                                    'mt-px block text-xs max-sm:inline',
                                    'font-medium text-[#7a5200]' => $status === 'expiring',
                                    'font-medium text-[#a32222]' => $status === 'expired',
                                    'text-gray-600' => ! in_array($status, ['expiring', 'expired'], true),
                                ])><span class="text-gray-600 sm:hidden" aria-hidden="true">· </span>{{ $days((int) $license->days_until_expiry) }}</span>
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        {{-- On phones the price starts the third line, with Renew after it. --}}
                        <td class="text-right tabular-nums max-sm:basis-[calc(100%_-_6rem)]">
                            @if($license->price !== null)
                                {{ number_format((float) $license->price, 2) }} <span class="text-gray-500">{{ $currency }}{{ $perTerm[$license->term] ?? '' }}</span>
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        <td data-cell="status"><x-list.badge :status="$status" /></td>
                        <td @class(['w-px text-right', 'max-sm:!hidden' => ! $renew])>
                            @if($renew)
                                <a href="{{ route('licenses.edit', $license) }}" class="{{ $link }}">Renew<span class="sr-only">: {{ $name }}</span></a>
                            @else
                                {{-- Without subscriptions.edit there is no license page: the client's Licenses tab shows it. --}}
                                <a href="{{ $canEdit ? route('licenses.edit', $license) : route('clients.show', [$license->client_id, 'tab' => 'licenses']) }}"
                                   class="rounded-sm text-gray-500 hover:text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">Open<span class="sr-only">: {{ $name }}</span></a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-list.empty colspan="7" :clear="$filtered ? ListPage::url(['q' => null, 'product' => null, 'term' => null, 'view' => null]) : null">
                        @if(! $filtered)
                            No licenses yet.
                        @elseif($search !== '')
                            No licenses match “{{ $search }}”{{ $view !== 'all' || $product || $term ? ' with these filters' : '' }}.
                        @else
                            No licenses match these filters.
                        @endif
                    </x-list.empty>
                @endforelse
            </x-list.table>
        </div>
    </div>
</x-app-layout>
