{{-- One client's branches. Rows from BranchController::index; Database only for users with credentials.view.
     Editing and deleting a branch are on its edit page and the client's page, not in the rows. --}}
@use('App\Support\ListPage')
<x-app-layout>
    @php
        $currency = \App\Support\Settings::currency();
        $days = fn (int $n) => match (true) { $n === 0 => 'today', $n === 1 => 'in 1 day', $n > 1 => "in {$n} days", $n === -1 => '1 day ago', default => abs($n) . ' days ago' };
        $sub = 'mt-px block text-xs font-normal text-gray-600';
        $perTerm = ['monthly' => '/mo', 'annual' => '/yr'];
        $notes = [
            'name' => ['asc' => 'Sorted by name', 'desc' => 'Sorted by name, Z to A'],
            'ends' => ['asc' => 'Soonest end date first', 'desc' => 'Latest end date first'],
        ];
        $total = $branches->total();
        $columns = 5 + ($canDatabase ? 1 : 0);
    @endphp

    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        {{-- The result of a save or delete, and a refused delete sent back here. --}}
        <x-flash />

        <div>
            <nav aria-label="Breadcrumb" class="mb-1.5 text-[13px] text-gray-600">
                <a href="{{ route('clients.index') }}" class="hover:underline">Clients</a> /
                <a href="{{ route('clients.show', $client) }}" class="hover:underline">{{ $client->name }}</a> /
                <span aria-current="page">Branches</span>
            </nav>
            <x-list.header title="Branches" :count="$total . ' ' . Str::plural('branch', $total) . ' of ' . $client->name">
                @can('clients.edit')
                    <x-slot:actions>
                        <a href="{{ route('branches.create', $client) }}" class="btn-primary">@include('dashboard.icon', ['name' => 'plus', 'class' => 'h-4 w-4'])Add branch</a>
                    </x-slot:actions>
                @endcan
            </x-list.header>
        </div>

        <div class="space-y-3">
            <x-list.filters :search="$search" placeholder="Name or location…" label="Search branches"
                            :clear="$search !== '' ? ListPage::url(['q' => null]) : null" :note="$notes[$sorting['column']][$sorting['dir']]" />

            <x-list.table :rows="$branches" :caption="'Branches of ' . $client->name">
                <x-slot:head>
                    <x-list.sort column="name" label="Branch" :sorting="$sorting" />
                    <th scope="col">License</th>
                    <x-list.sort column="ends" label="Ends" :sorting="$sorting" />
                    <th scope="col" class="!text-right">Price per term</th>
                    <th scope="col">Status</th>
                    @if($canDatabase)
                        <th scope="col">Database</th>
                    @endif
                </x-slot:head>

                @forelse($branches as $row)
                    @php
                        $branch = $row['branch'];
                        $license = $row['license'];
                        $status = \App\Models\ClientProductSubscription::statusOf($license);
                        $database = collect([$branch->db_name, $branch->db_host])->filter()->implode(' @ ');
                    @endphp
                    <tr>
                        <td data-cell="main">
                            <a href="{{ route('branches.show', [$client, $branch]) }}" class="rounded-sm font-medium text-gray-900 hover:text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">{{ $branch->name }}</a>
                            @if($branch->location)
                                <span class="{{ $sub }}">{{ $branch->location }}</span>
                            @endif
                        </td>
                        <td @class(['max-sm:!hidden' => ! $license])>
                            @if($license)
                                {{ $license->product?->name }}{{ $license->plan ? ' · ' . $license->plan->name : '' }}{{ $license->term ? ' · ' . $license->term : '' }}
                            @else
                                <span class="text-gray-400">None</span>
                            @endif
                        </td>
                        <td @class(['max-sm:!hidden' => ! $license?->end_date])>
                            @if($license?->end_date)
                                {{ $license->end_date->format('j M Y') }}
                                <span @class([
                                    'mt-px block text-xs max-sm:inline',
                                    'font-medium text-[#7a5200]' => $status === 'expiring',
                                    'font-medium text-[#a32222]' => $status === 'expired',
                                    'text-gray-600' => ! in_array($status, ['expiring', 'expired'], true),
                                ])><span class="text-gray-600 sm:hidden" aria-hidden="true">· </span>{{ $days((int) today()->diffInDays($license->end_date, false)) }}</span>
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        <td @class(['text-right tabular-nums', 'max-sm:!hidden' => $license?->price === null])>
                            @if($license?->price !== null)
                                {{ number_format((float) $license->price, 2) }} <span class="text-gray-500">{{ $currency }}{{ $perTerm[$license->term] ?? '' }}</span>
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        <td data-cell="status"><x-list.badge :status="$status" /></td>
                        @if($canDatabase)
                            <td @class(['max-sm:!hidden' => $database === ''])>
                                @if($database !== '')
                                    <span class="text-gray-400 sm:hidden">Database</span> {{ $database }}
                                @else
                                    <span class="text-gray-400">—</span>
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <x-list.empty :colspan="$columns" :clear="$search !== '' ? ListPage::url(['q' => null]) : null">
                        @if($search !== '')
                            No branches match “{{ $search }}”.
                        @else
                            {{ $client->name }} has no branches yet.
                        @endif
                    </x-list.empty>
                @endforelse
            </x-list.table>
        </div>
    </div>
</x-app-layout>
