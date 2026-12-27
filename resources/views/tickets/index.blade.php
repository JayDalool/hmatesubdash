<x-page eyebrow="Support" title="Tickets" subtitle="Tickets from each customer's H-Mate arrive here automatically. Replies are sent back to their H-Mate.">
    @can('tickets.edit')
        <x-slot name="actions">
            <a href="{{ route('tickets.create') }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">+ Log a ticket</a>
        </x-slot>
    @endcan

    <section class="flex flex-wrap gap-2 text-sm">
        @foreach(['open' => 'All open', 'mine' => 'Mine', 'escalated' => 'Escalated', 'all' => 'All'] as $key => $label)
            <a href="{{ route('tickets.index', ['view' => $key]) }}"
               class="px-4 py-2 rounded-xl border {{ $view === $key ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50' }}">{{ $label }}</a>
        @endforeach
        <span class="px-2 py-2 text-slate-500">
            @foreach(\App\Models\Ticket::OPEN_STATUSES as $s)
                {{ config("tickets.statuses.$s") }}: {{ $counts[$s] ?? 0 }}@if(! $loop->last) · @endif
            @endforeach
        </span>
    </section>

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-4">
        <form method="GET" action="{{ route('tickets.index') }}" class="grid grid-cols-1 md:grid-cols-6 gap-2">
            <input type="hidden" name="view" value="{{ $view }}">
            <input type="text" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number, subject, client…" class="input md:col-span-2">
            <select name="status" class="input" aria-label="Status">
                <option value="">Any status</option>
                @foreach(config('tickets.statuses') as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="priority" class="input" aria-label="Priority">
                <option value="">Any priority</option>
                @foreach(config('tickets.priorities') as $value => $p)
                    <option value="{{ $value }}" @selected(($filters['priority'] ?? '') === $value)>{{ $p['label'] }}</option>
                @endforeach
            </select>
            <select name="assigned" class="input" aria-label="Assigned to">
                <option value="">Anyone</option>
                <option value="none" @selected(($filters['assigned'] ?? '') === 'none')>Unassigned</option>
                @foreach($staff as $user)
                    <option value="{{ $user->id }}" @selected(($filters['assigned'] ?? '') == $user->id)>{{ $user->name }}</option>
                @endforeach
            </select>
            <button class="btn-primary">Filter</button>
        </form>
    </section>

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-5 py-3 text-left font-semibold">Ticket</th>
                        <th class="px-5 py-3 text-left font-semibold">Client</th>
                        <th class="px-5 py-3 text-left font-semibold">State</th>
                        <th class="px-5 py-3 text-left font-semibold">Assigned</th>
                        <th class="px-5 py-3 text-left font-semibold">Received</th>
                        <th class="px-5 py-3 text-left font-semibold">Last activity</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($tickets as $ticket)
                        <tr class="border-t border-slate-100 hover:bg-slate-50 align-top">
                            <td class="px-5 py-3">
                                <a href="{{ route('tickets.show', $ticket) }}" class="font-medium text-indigo-700 hover:underline">{{ $ticket->number }}</a>
                                <div class="text-slate-900">{{ $ticket->subject }}</div>
                            </td>
                            <td class="px-5 py-3 text-slate-700">{{ $ticket->client?->name }}{{ $ticket->branch ? ' · ' . $ticket->branch->name : '' }}</td>
                            <td class="px-5 py-3"><div class="flex flex-wrap gap-1">@include('tickets.partials.badges', ['ticket' => $ticket])</div></td>
                            <td class="px-5 py-3 text-slate-600">{{ $ticket->assignee?->name ?? '—' }}{{ $ticket->department ? ' · ' . $ticket->department : '' }}</td>
                            <td class="px-5 py-3 text-slate-600 whitespace-nowrap">{{ $ticket->created_at->format('Y-m-d H:i') }}</td>
                            <td class="px-5 py-3 text-slate-600 whitespace-nowrap">{{ $ticket->last_activity_at?->diffForHumans() ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-8 text-center text-slate-500">No tickets here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3">{{ $tickets->links() }}</div>
    </section>
</x-page>
