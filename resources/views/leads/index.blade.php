<x-page eyebrow="Sales" title="Leads" subtitle="Potential customers and their follow-ups.">
    @can('leads.edit')
        <x-slot name="actions">
            <a href="{{ route('leads.create') }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">+ Add lead</a>
        </x-slot>
    @endcan

    <section class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-7 gap-3">
        @foreach(config('leads.stages') as $key => $label)
            @php($row = $pipeline->get($key))
            <a href="{{ route('leads.index', ['stage' => $key]) }}" class="bg-white rounded-2xl border shadow-sm p-4 hover:bg-slate-50 {{ $stage === $key ? 'border-indigo-400' : 'border-slate-200' }}">
                <p class="text-sm text-slate-500">{{ $label }}</p>
                <p class="mt-1 text-xl font-bold text-slate-900">{{ $row->leads ?? 0 }}</p>
                <p class="text-xs text-slate-500">{{ \App\Support\Money::format($row->value ?? 0, \App\Support\Settings::currency()) }}</p>
            </a>
        @endforeach
        <a href="{{ route('leads.index', ['stage' => 'due']) }}" class="bg-white rounded-2xl border shadow-sm p-4 hover:bg-slate-50 {{ $stage === 'due' ? 'border-indigo-400' : 'border-slate-200' }}">
            <p class="text-sm text-slate-500">Follow-up due</p>
            <p class="mt-1 text-xl font-bold {{ $due ? 'text-rose-600' : 'text-slate-900' }}">{{ $due }}</p>
            <p class="text-xs text-slate-500">today or earlier</p>
        </a>
    </section>

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-4">
        <form method="GET" action="{{ route('leads.index') }}" class="flex flex-col sm:flex-row gap-2">
            @if($stage)<input type="hidden" name="stage" value="{{ $stage }}">@endif
            <input type="text" name="q" value="{{ $search }}" placeholder="Company, contact, email or phone…" class="input sm:w-80" aria-label="Search leads">
            <select name="owner" class="input sm:w-56" aria-label="Owner">
                <option value="">Any owner</option>
                @foreach($staff as $user)
                    <option value="{{ $user->id }}" @selected((int) request('owner') === $user->id)>{{ $user->name }}</option>
                @endforeach
            </select>
            <button class="btn-primary">Filter</button>
            @if($stage || $search || request('owner'))<a href="{{ route('leads.index') }}" class="btn-secondary">Open leads</a>@endif
        </form>
    </section>

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-5 py-3 text-left font-semibold">Company</th>
                        <th class="px-5 py-3 text-left font-semibold">Stage</th>
                        <th class="px-5 py-3 text-left font-semibold">Interested in</th>
                        <th class="px-5 py-3 text-right font-semibold">Expected value</th>
                        <th class="px-5 py-3 text-left font-semibold">Owner</th>
                        <th class="px-5 py-3 text-left font-semibold">Next follow-up</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($leads as $lead)
                        <tr class="border-t border-slate-100 hover:bg-slate-50">
                            <td class="px-5 py-3">
                                <a href="{{ route('leads.show', $lead) }}" class="font-medium text-indigo-700 hover:underline">{{ $lead->company_name }}</a>
                                <div class="text-xs text-slate-500">{{ $lead->contact_name }}</div>
                            </td>
                            <td class="px-5 py-3"><span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold {{ $lead->stageBadge() }}">{{ $lead->stageLabel() }}</span></td>
                            <td class="px-5 py-3 text-slate-600">{{ $lead->product?->name ?? '—' }}</td>
                            <td class="px-5 py-3 text-right text-slate-700">{{ $lead->expected_value !== null ? \App\Support\Money::format($lead->expected_value) : '—' }}</td>
                            <td class="px-5 py-3 text-slate-600">{{ $lead->owner?->name ?? '—' }}</td>
                            <td class="px-5 py-3 whitespace-nowrap {{ $lead->isFollowUpDue() ? 'text-rose-600 font-semibold' : 'text-slate-600' }}">{{ $lead->next_follow_up_on?->format('Y-m-d') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-8 text-center text-slate-500">No leads here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3">{{ $leads->links() }}</div>
    </section>
</x-page>
