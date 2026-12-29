{{-- Contracts with their balances. Rows from ContractController::index; paid, balance, overdue and next due
     come from each contract's payment schedule. --}}
@use('App\Support\ListPage')
@use('App\Support\Money')
<x-app-layout>
    @php
        $date = fn ($date) => $date->format('j M Y');
        $sub = 'mt-px block text-xs font-normal text-gray-600';
        $tones = ['draft' => 'off', 'active' => 'good', 'completed' => 'info', 'cancelled' => 'off', 'terminated' => 'off'];
        $notes = [
            'start' => ['desc' => 'Latest start first', 'asc' => 'Earliest start first'],
            'client' => ['asc' => 'Sorted by client', 'desc' => 'Sorted by client, Z to A'],
            'value' => ['desc' => 'Highest value first', 'asc' => 'Lowest value first'],
            'balance' => ['desc' => 'Highest balance first', 'asc' => 'Lowest balance first'],
            'overdue' => ['desc' => 'Most overdue first', 'asc' => 'Least overdue first'],
            'next' => ['asc' => 'Soonest due first', 'desc' => 'Latest due first'],
        ];
        $total = $views['all'][1];
        $filters = $search !== '' || $client;
        $filtered = $filters || $view !== 'all';
        $figures = ['value' => 'Open contract value', 'paid' => 'Paid', 'balance' => 'Balance', 'overdue' => 'Overdue'];
    @endphp

    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        {{-- A deleted contract comes back here. --}}
        <x-flash />

        <x-list.header title="Contracts" :count="$total . ' ' . Str::plural('contract', $total) . ' · ' . $open . ' open'">
            @can('commercial.edit')
                <x-slot:actions>
                    <a href="{{ route('contracts.create') }}" class="btn-primary">@include('dashboard.icon', ['name' => 'plus', 'class' => 'h-4 w-4'])New contract</a>
                </x-slot:actions>
            @endcan
        </x-list.header>

        <section aria-label="Totals">
            <dl class="grid grid-cols-2 gap-px overflow-hidden rounded-[10px] border border-black/[.08] bg-black/[.08] lg:grid-cols-4">
                @foreach($figures as $key => $label)
                    <div class="min-w-0 bg-white px-3.5 py-2.5">
                        <dt class="text-xs text-gray-600">{{ $label }}</dt>
                        <dd @class(['mt-0.5 text-[15px] font-semibold tabular-nums', 'text-[#a32222]' => $key === 'overdue' && array_sum($totals['overdue']) > 0])>{{ Money::formatTotals($totals[$key]) }}</dd>
                    </div>
                @endforeach
            </dl>
            <p class="mt-1.5 text-xs text-gray-600">Draft and active contracts in this view, per currency.</p>
        </section>

        <div class="space-y-3">
            <x-list.views :views="$views" :current="$view" label="Contracts by status" />

            <x-list.filters :search="$search" placeholder="Number or client…" label="Search contracts"
                            :clear="$filters ? ListPage::url(['q' => null, 'client_id' => null]) : null" :note="$notes[$sorting['column']][$sorting['dir']]">
                <x-list.select name="client_id" label="Client" any="Any client" :options="$clients" :value="$client" />
            </x-list.filters>

            <x-list.table :rows="$contracts" caption="Contracts">
                <x-slot:head>
                    <x-list.sort column="start" label="Contract" :sorting="$sorting" />
                    <x-list.sort column="client" label="Client" :sorting="$sorting" />
                    <x-list.sort column="value" label="Value" :sorting="$sorting" align="right" />
                    <x-list.sort column="balance" label="Balance" :sorting="$sorting" align="right" />
                    <x-list.sort column="overdue" label="Overdue" :sorting="$sorting" align="right" />
                    <x-list.sort column="next" label="Next due" :sorting="$sorting" />
                    <th scope="col">Status</th>
                </x-slot:head>

                @forelse($contracts as $row)
                    @php
                        $contract = $row['contract'];
                        $next = $row['next'];
                    @endphp
                    <tr>
                        <td data-cell="main">
                            <a href="{{ route('contracts.show', $contract) }}" class="rounded-sm font-medium text-gray-900 hover:text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">{{ $contract->number }}</a>
                            <span class="{{ $sub }}">{{ $date($contract->start_date) }} – {{ $contract->end_date ? $date($contract->end_date) : 'no end date' }}</span>
                        </td>
                        <td>{{ $contract->client?->name }}</td>
                        <td class="text-right tabular-nums">
                            <span class="text-gray-400 sm:hidden">Value</span>
                            {{ Money::format($contract->value, $contract->currency) }}
                            <span class="{{ $sub }} max-sm:inline"><span class="sm:hidden" aria-hidden="true">· </span>{{ Money::format($row['paid']) }} paid</span>
                        </td>
                        <td class="text-right tabular-nums">
                            <span class="text-gray-400 sm:hidden">Balance</span>
                            {{ Money::format($row['balance'], $contract->currency) }}
                        </td>
                        <td @class(['text-right tabular-nums', 'max-sm:!hidden' => $row['overdue'] <= 0])>
                            @if($row['overdue'] > 0)
                                <span class="text-gray-400 sm:hidden">Overdue</span>
                                <span class="font-medium text-[#a32222]">{{ Money::format($row['overdue'], $contract->currency) }}</span>
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        <td @class(['max-sm:!hidden' => ! $next])>
                            @if($next)
                                <span class="text-gray-400 sm:hidden">Next due</span>
                                <span @class(['font-medium text-[#a32222]' => $next->status() === 'overdue'])>{{ $date($next->due_date) }}</span>
                                <span class="{{ $sub }} max-sm:inline"><span class="sm:hidden" aria-hidden="true">· </span>{{ Money::format($next->outstanding(), $contract->currency) }}</span>
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        <td data-cell="status"><x-list.badge :tone="$tones[$contract->status] ?? 'off'" :text="$contract->statusLabel()" /></td>
                    </tr>
                @empty
                    <x-list.empty colspan="7" :clear="$filtered ? ListPage::url(['q' => null, 'client_id' => null, 'view' => null]) : null">
                        @if(! $filtered)
                            No contracts yet.
                        @elseif($search !== '')
                            No contracts match “{{ $search }}”{{ $view !== 'all' || $client ? ' with these filters' : '' }}.
                        @else
                            No contracts match these filters.
                        @endif
                    </x-list.empty>
                @endforelse
            </x-list.table>
        </div>
    </div>
</x-app-layout>
