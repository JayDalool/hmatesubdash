{{-- H-Mate installations. Rows from InstallationController::index; the whole page needs installations.manage. --}}
@use('App\Support\ListPage')
<x-app-layout>
    @php
        $sub = 'mt-px block text-xs font-normal text-gray-600';
        $notes = [
            'name' => ['asc' => 'Sorted by name', 'desc' => 'Sorted by name, Z to A'],
            'client' => ['asc' => 'Sorted by client', 'desc' => 'Sorted by client, Z to A'],
            'seen' => ['asc' => 'Longest since the last call first', 'desc' => 'Latest call first'],
        ];
        $total = $views['all'][1];
        $filtered = $search !== '' || $view !== 'all';
    @endphp

    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        <x-flash />

        <x-list.header title="H-Mate installations" :count="$total . ' ' . Str::plural('installation', $total) . ($failing ? ' · ' . $failing . ' with failed webhook deliveries' : '')">
            <x-slot:actions>
                <a href="{{ route('installations.create') }}" class="btn-primary">@include('dashboard.icon', ['name' => 'plus', 'class' => 'h-4 w-4'])Add installation</a>
            </x-slot:actions>
        </x-list.header>

        <div class="space-y-3">
            <x-list.views :views="$views" :current="$view" label="Installations by status" />

            <x-list.filters :search="$search" placeholder="Name, instance ID or client…" label="Search installations"
                            :clear="$search !== '' ? ListPage::url(['q' => null]) : null" :note="$notes[$sorting['column']][$sorting['dir']]" />

            <x-list.table :rows="$installations" caption="H-Mate installations">
                <x-slot:head>
                    <x-list.sort column="name" label="Installation" :sorting="$sorting" />
                    <x-list.sort column="client" label="Client" :sorting="$sorting" />
                    <th scope="col">Webhook</th>
                    <x-list.sort column="seen" label="Last call" :sorting="$sorting" />
                    <th scope="col">Status</th>
                </x-slot:head>

                @forelse($installations as $installation)
                    <tr>
                        <td data-cell="main">
                            <a href="{{ route('installations.show', $installation) }}" class="rounded-sm font-medium text-gray-900 hover:text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">{{ $installation->name }}</a>
                            <span class="{{ $sub }}">{{ $installation->instance_id }}{{ $installation->product ? ' · ' . $installation->product->name : '' }}</span>
                        </td>
                        <td>{{ $installation->client?->name }}{{ $installation->branch ? ' · ' . $installation->branch->name : '' }}</td>
                        {{-- On phones only when deliveries failed. --}}
                        <td @class(['max-sm:!hidden' => ! $installation->failed_deliveries_count])>
                            <span @class(['max-sm:hidden', 'text-gray-400' => ! $installation->webhook_url])>{{ $installation->webhook_url ? parse_url($installation->webhook_url, PHP_URL_HOST) : 'not set' }}</span>
                            @if($installation->failed_deliveries_count)
                                <span class="font-medium text-[#a32222] sm:ml-1">{{ $installation->failed_deliveries_count }} failed</span>
                            @endif
                        </td>
                        <td>
                            <span class="text-gray-400 sm:hidden">Last call</span>
                            <span @class(['text-gray-400' => ! $installation->last_seen_at])>{{ $installation->last_seen_at?->diffForHumans() ?? 'never' }}</span>
                        </td>
                        <td data-cell="status">
                            <x-list.badge :tone="$installation->status === 'active' ? 'good' : 'off'" :text="ucfirst($installation->status)" />
                        </td>
                    </tr>
                @empty
                    <x-list.empty colspan="5" :clear="$filtered ? ListPage::url(['q' => null, 'view' => null]) : null">
                        @if(! $filtered)
                            No installations yet.
                        @elseif($search !== '')
                            No installations match “{{ $search }}”{{ $view !== 'all' ? ' in this view' : '' }}.
                        @else
                            No installations match this view.
                        @endif
                    </x-list.empty>
                @endforelse
            </x-list.table>

            <p class="text-xs text-gray-600">Tickets are accepted only from installations listed here, each with its own API key.</p>
        </div>
    </div>
</x-app-layout>
