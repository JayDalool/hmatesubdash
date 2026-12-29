{{-- The clients list. Rows from ClientController::index; Open tickets and Overdue only for users who may see them. --}}
@use('App\Support\ListPage')
@use('App\Support\Money')
<x-app-layout>
    @php
        $date = fn ($date) => $date->format('j M Y');
        $days = fn (int $n) => match (true) { $n === 0 => 'today', $n === 1 => 'in 1 day', $n > 1 => "in {$n} days", $n === -1 => '1 day ago', default => abs($n) . ' days ago' };
        $sub = 'mt-px block text-xs font-normal text-gray-600';
        $notes = [
            'name' => ['asc' => 'Sorted by name', 'desc' => 'Sorted by name, Z to A'],
            'renewal' => ['asc' => 'Soonest renewal first', 'desc' => 'Latest renewal first'],
            'tickets' => ['asc' => 'Fewest open tickets first', 'desc' => 'Most open tickets first'],
            'overdue' => ['asc' => 'Least overdue first', 'desc' => 'Most overdue first'],
        ];
        $filtered = $search !== '' || $view !== 'all';
        $columns = 4 + ($canTickets ? 1 : 0) + ($canCommercial ? 1 : 0);
    @endphp

    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        {{-- The result of a save or delete, and a refused delete sent back here. --}}
        <x-flash />

        <x-list.header title="Clients" :count="$total . ' ' . Str::plural('client', $total) . ' · ' . $running . ' with a running license'">
            @can('clients.edit')
                <x-slot:actions>
                    <a href="{{ route('clients.create') }}" class="btn-primary">@include('dashboard.icon', ['name' => 'plus', 'class' => 'h-4 w-4'])Add client</a>
                </x-slot:actions>
            @endcan
        </x-list.header>

        <div class="space-y-3">
            <x-list.views :views="$views" :current="$view" label="Clients by license status" />

            <x-list.filters :search="$search" placeholder="Name or location…" label="Search clients"
                            :clear="$search !== '' ? ListPage::url(['q' => null]) : null" :note="$notes[$sorting['column']][$sorting['dir']]" />

            <x-list.table :rows="$clients" caption="Clients">
                <x-slot:head>
                    <x-list.sort column="name" label="Client" :sorting="$sorting" />
                    <th scope="col">Licenses</th>
                    <x-list.sort column="renewal" label="Next renewal" :sorting="$sorting" />
                    <th scope="col">Status</th>
                    @if($canTickets)
                        <x-list.sort column="tickets" label="Open tickets" :sorting="$sorting" align="right" />
                    @endif
                    @if($canCommercial)
                        <x-list.sort column="overdue" label="Overdue" :sorting="$sorting" align="right" />
                    @endif
                </x-slot:head>

                @forelse($clients as $row)
                    @php
                        $client = $row['client'];
                        $place = collect([$client->location, $client->branches_count ? $client->branches_count . ' ' . Str::plural('branch', $client->branches_count) : null])->filter()->implode(' · ');
                        $renewal = $row['renewal'];
                    @endphp
                    <tr>
                        <td data-cell="main">
                            <a href="{{ route('clients.show', $client) }}" class="rounded-sm font-medium text-gray-900 hover:text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">{{ $client->name }}</a>
                            @if($place !== '')
                                <span class="{{ $sub }}">{{ $place }}</span>
                            @endif
                        </td>
                        <td>{{ $row['running'] ? $row['running'] . ' active' : ($row['licenses'] ? 'None running' : 'None') }}</td>
                        <td @class(['max-sm:!hidden' => ! $renewal])>
                            @if($renewal)
                                {{ $row['ended'] ? 'Ended ' : '' }}{{ $date($renewal->end_date) }}
                                <span class="{{ $sub }} max-sm:inline"><span class="sm:hidden" aria-hidden="true">· </span>{{ $renewal->plan?->name ?? $renewal->product?->name }}{{ $renewal->term ? ' · ' . $renewal->term : '' }} · <span @class([
                                    'font-medium text-[#7a5200]' => $renewal->calculated_status === 'expiring',
                                    'font-medium text-[#a32222]' => $row['ended'],
                                ])>{{ $days((int) today()->diffInDays($renewal->end_date, false)) }}</span></span>
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        <td data-cell="status"><x-list.badge :status="$row['status']" /></td>
                        @if($canTickets)
                            <td @class(['text-right tabular-nums', 'max-sm:!hidden' => ! $row['open_tickets']])>
                                <span class="text-gray-400 sm:hidden">Open tickets</span>
                                <span @class(['text-gray-400' => ! $row['open_tickets']])>{{ $row['open_tickets'] }}</span>
                            </td>
                        @endif
                        @if($canCommercial)
                            <td @class(['text-right tabular-nums', 'max-sm:!hidden' => ! $row['overdue']])>
                                @if($row['overdue'])
                                    <span class="text-gray-400 sm:hidden">Overdue</span>
                                    <span class="font-medium text-[#a32222]">{{ Money::formatTotals($row['overdue']) }}</span>
                                @else
                                    <span class="text-gray-400">—</span>
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <x-list.empty :colspan="$columns" :clear="$filtered ? ListPage::url(['q' => null, 'view' => null]) : null">
                        @if(! $filtered)
                            No clients yet.
                        @elseif($search !== '')
                            No clients match “{{ $search }}”{{ $view !== 'all' ? ' in this view' : '' }}.
                        @else
                            No clients match this view.
                        @endif
                    </x-list.empty>
                @endforelse
            </x-list.table>
        </div>
    </div>
</x-app-layout>
