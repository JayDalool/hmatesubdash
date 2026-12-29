{{-- The ticket inbox. Rows from TicketController::index; the views keep their old ?view= values. --}}
@use('App\Support\ListPage')
<x-app-layout>
    @php
        $sub = 'mt-px block text-xs font-normal text-gray-600';
        $statusTone = ['new' => 'info', 'open' => 'suspended', 'in_progress' => 'violet', 'pending_customer' => 'off', 'resolved' => 'good', 'closed' => 'off'];
        $priorityDot = ['critical' => 'bg-[#dc3c3d]', 'high' => 'bg-[#f18a59]', 'medium' => 'bg-[#fbb315]', 'low' => 'bg-[#a3a3a3]'];
        $notes = [
            'priority' => ['desc' => 'Most urgent first, then longest waiting', 'asc' => 'Least urgent first'],
            'received' => ['asc' => 'Oldest first', 'desc' => 'Newest first'],
            'activity' => ['desc' => 'Latest activity first', 'asc' => 'Oldest activity first'],
        ];
        // Open statuses carry their count of open tickets, as the old status line did.
        $statuses = collect(config('tickets.statuses'))->map(fn ($label, $key) => isset($byStatus[$key]) ? "{$label} ({$byStatus[$key]})" : $label);
        $priorities = collect(config('tickets.priorities'))->map(fn ($p) => $p['label'])->reverse();
        $people = ['none' => 'Unassigned'] + $staff->pluck('name', 'id')->all();
        $noFilters = ['q' => null, 'status' => null, 'priority' => null, 'assigned' => null, 'client_id' => null, 'department' => null];
        $hasFilters = $search !== '' || array_filter($filters);
        $received = fn ($date) => $date->format($date->year === now()->year ? 'j M H:i' : 'j M Y H:i');
        $empty = ['open' => 'No open tickets.', 'mine' => 'No open tickets are assigned to you.', 'escalated' => 'No escalated tickets are open.', 'all' => 'No tickets yet.'];
    @endphp

    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        <x-flash />

        <x-list.header title="Tickets" :count="$open . ' open · ' . $pastTarget . ' past target · ' . $unassigned . ' unassigned'">
            @can('tickets.edit')
                <x-slot:actions>
                    <a href="{{ route('tickets.create') }}" class="btn-primary">@include('dashboard.icon', ['name' => 'plus', 'class' => 'h-4 w-4'])Log a ticket</a>
                </x-slot:actions>
            @endcan
        </x-list.header>

        <div class="space-y-3">
            <x-list.views :views="$views" :current="$view" label="Ticket views" />

            <x-list.filters :search="$search" placeholder="Number, subject, client…" label="Search tickets"
                            :clear="$hasFilters ? ListPage::url($noFilters) : null" :note="$notes[$sorting['column']][$sorting['dir']]">
                <x-list.select name="status" label="Status" any="Any status" :options="$statuses" :value="$filters['status']" />
                <x-list.select name="priority" label="Priority" any="Any priority" :options="$priorities" :value="$filters['priority']" />
                <x-list.select name="assigned" label="Assigned to" any="Anyone" :options="$people" :value="$filters['assigned']" />
                {{-- Search covers the client's name; the select shows the client a link here asked for. --}}
                @if($filters['client_id'])
                    <x-list.select name="client_id" label="Client" any="Any client" :options="$clients" :value="$filters['client_id']" />
                @endif
                @if($filters['department'])
                    <input type="hidden" name="department" value="{{ $filters['department'] }}">
                @endif
            </x-list.filters>

            <x-list.table :rows="$tickets" caption="Tickets">
                <x-slot:head>
                    <th scope="col">Ticket</th>
                    <th scope="col">Client</th>
                    <x-list.sort column="priority" label="Priority" :sorting="$sorting" />
                    <th scope="col">Status</th>
                    <th scope="col">Assigned</th>
                    <x-list.sort column="received" label="Received" :sorting="$sorting" />
                    <x-list.sort column="activity" label="Last activity" :sorting="$sorting" />
                </x-slot:head>

                @forelse($tickets as $ticket)
                    @php
                        $late = $ticket->isOverdue();
                        $flags = array_filter([$ticket->escalated_at ? 'Escalated' : null, $late ? 'past target' : null]);
                    @endphp
                    <tr>
                        <td data-cell="main">
                            <a href="{{ route('tickets.show', $ticket) }}" class="rounded-sm font-medium text-gray-900 hover:text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">{{ $ticket->subject }}</a>
                            <span class="{{ $sub }}">{{ $ticket->number }}</span>
                        </td>
                        <td>
                            {{ $ticket->client?->name }}
                            @if($ticket->branch)
                                <span class="{{ $sub }} max-sm:inline"><span class="sm:hidden" aria-hidden="true">· </span>{{ $ticket->branch->name }}</span>
                            @endif
                        </td>
                        <td>
                            <span @class(['inline-flex items-center gap-1.5', 'font-medium text-[#a32222]' => $ticket->priority === 'critical'])>
                                <span class="h-2 w-2 shrink-0 rounded-[2px] {{ $priorityDot[$ticket->priority] ?? 'bg-[#a3a3a3]' }}" aria-hidden="true"></span>{{ $ticket->priorityLabel() }}
                            </span>
                        </td>
                        <td data-cell="status">
                            <x-list.badge :tone="$statusTone[$ticket->status] ?? 'off'" :text="$ticket->statusLabel()" :dot="false" />
                            @if($flags)
                                <span class="mt-0.5 flex items-center gap-1 text-xs text-[#9a4416] max-sm:justify-end">
                                    @include('dashboard.icon', ['name' => $late ? 'clock' : 'alert', 'class' => 'h-3 w-3'])
                                    {{ ucfirst(implode(' · ', $flags)) }}
                                </span>
                            @endif
                        </td>
                        <td>
                            @if($ticket->assignee)
                                {{ $ticket->assignee->name }}
                            @else
                                <span @class(['font-medium text-[#7a5200]' => $ticket->isOpen(), 'text-gray-500' => ! $ticket->isOpen()])>Unassigned</span>
                            @endif
                            @if($ticket->department)
                                <span class="{{ $sub }} max-sm:inline"><span class="sm:hidden" aria-hidden="true">· </span>{{ $ticket->department }}</span>
                            @endif
                        </td>
                        <td class="max-sm:!hidden">{{ $received($ticket->created_at) }}</td>
                        <td @class(['max-sm:!hidden' => ! $ticket->last_activity_at])>
                            @if($ticket->last_activity_at)
                                <span title="{{ $ticket->last_activity_at->format('j M Y H:i') }}">{{ $ticket->last_activity_at->diffForHumans() }}</span>
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-list.empty colspan="7" :clear="$hasFilters ? ListPage::url($noFilters) : null">
                        @if(! $hasFilters)
                            {{ $empty[$view] }}
                        @elseif($search !== '')
                            No tickets match “{{ $search }}”{{ array_filter($filters) ? ' with these filters' : '' }} in this view.
                        @else
                            No tickets match these filters in this view.
                        @endif
                    </x-list.empty>
                @endforelse
            </x-list.table>
        </div>
    </div>
</x-app-layout>
