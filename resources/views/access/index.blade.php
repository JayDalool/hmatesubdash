{{-- Live access requests. Rows from AccessRequestController::index; the page needs access.view, a new
     request access.request. Approving, starting, closing and revoking stay on the request's page. --}}
@use('App\Models\AccessRequest')
@use('App\Support\ListPage')
<x-app-layout>
    @php
        $sub = 'mt-px block text-xs font-normal text-gray-600';
        $notes = [
            'number' => ['asc' => 'Oldest request first', 'desc' => 'Newest request first'],
            'client' => ['asc' => 'Sorted by customer', 'desc' => 'Sorted by customer, Z to A'],
            'window' => ['asc' => 'Earliest window first', 'desc' => 'Latest window first'],
        ];
        $tones = ['pending' => 'warning', 'approved' => 'info', 'active' => 'good', 'closed' => 'off', 'rejected' => 'critical', 'revoked' => 'critical', 'expired' => 'off', 'cancelled' => 'off'];
        $filters = $search !== '' || $status || $client;
        $count = $views['open'][1] . ' open · ' . $views['pending'][1] . ' waiting for approval'
            . ($missingSummary ? ' · ' . $missingSummary . ' missing a work summary' : '');
    @endphp

    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        <x-flash />

        <x-list.header title="Live access" :count="$count">
            @can('access.request')
                <x-slot:actions>
                    <a href="{{ route('access.create', array_filter(['client_id' => $client])) }}" class="btn-primary">@include('dashboard.icon', ['name' => 'plus', 'class' => 'h-4 w-4'])Request access</a>
                </x-slot:actions>
            @endcan
        </x-list.header>

        <div class="space-y-3">
            <x-list.views :views="$views" :current="$view" label="Access requests" />

            <x-list.filters :search="$search" placeholder="Number, customer or reason…" label="Search access requests"
                            :clear="$filters ? ListPage::url(['q' => null, 'status' => null, 'client_id' => null]) : null" :note="$notes[$sorting['column']][$sorting['dir']]">
                <x-list.select name="status" label="Status" any="Any status" :options="AccessRequest::STATUSES" :value="$status" />
                {{-- Only when a link (the client page) asks for one client; the search covers the rest. --}}
                @if($client)
                    <x-list.select name="client_id" label="Customer" any="Any customer" :options="$clients" :value="$client" />
                @endif
            </x-list.filters>

            <x-list.table :rows="$requests" caption="Access requests">
                <x-slot:head>
                    <x-list.sort column="number" label="Request" :sorting="$sorting" />
                    <x-list.sort column="client" label="Customer" :sorting="$sorting" />
                    <th scope="col">Technician</th>
                    <x-list.sort column="window" label="Window" :sorting="$sorting" />
                    <th scope="col">Status</th>
                </x-slot:head>

                @forelse($requests as $access)
                    <tr>
                        <td data-cell="main">
                            <a href="{{ route('access.show', $access) }}" class="rounded-sm font-medium text-gray-900 hover:text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">{{ $access->number }}</a>
                            <span class="{{ $sub }}">{{ Str::limit($access->reason, 70) }}</span>
                        </td>
                        <td>
                            {{ $access->client?->name }}{{ $access->branch ? ' · ' . $access->branch->name : '' }}
                            <span class="text-xs text-gray-600">({{ $access->environment }})</span>
                        </td>
                        <td>{{ $access->technician?->name }}</td>
                        <td>
                            @if($access->expires_at)
                                {{ ($access->started_at ?? $access->decided_at)?->format('j M Y H:i') }} → {{ ($access->ended_at ?? $access->expires_at)->format('H:i') }}
                            @else
                                <span class="text-gray-600">{{ $access->requested_minutes }} min requested</span>
                            @endif
                        </td>
                        <td data-cell="status">
                            <x-list.badge :tone="$tones[$access->status] ?? 'off'" :text="$access->statusLabel()" />
                            @if($access->needsSummary())
                                <span class="mt-px block text-xs font-medium text-[#a32222]">Work summary missing</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-list.empty colspan="5" :clear="$filters ? ListPage::url(['q' => null, 'status' => null, 'client_id' => null]) : null">
                        @if($search !== '')
                            No requests match “{{ $search }}”{{ $status || $client ? ' with these filters' : '' }}{{ $view !== 'all' ? ' in this view' : '' }}.
                        @elseif($filters)
                            No requests match these filters{{ $view !== 'all' ? ' in this view' : '' }}.
                        @elseif($view === 'open')
                            No open requests.
                        @elseif($view === 'all')
                            No access requests yet.
                        @else
                            No requests in this view.
                        @endif
                    </x-list.empty>
                @endforelse
            </x-list.table>

            <p class="text-xs text-gray-600">Access to a customer environment is requested, approved by a senior administrator, limited in time, and closed with a work summary.</p>
        </div>
    </div>
</x-app-layout>
