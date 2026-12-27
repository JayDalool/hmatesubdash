<x-page eyebrow="Technical" title="Live access" subtitle="Access to customer environments is requested, approved by a senior administrator, limited in time, and closed with a work summary.">
    @can('access.request')
        <x-slot name="actions">
            <a href="{{ route('access.create') }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">+ Request access</a>
        </x-slot>
    @endcan

    <section class="flex flex-wrap gap-2 text-sm">
        @foreach(['open' => 'Open', 'mine' => 'Mine', 'all' => 'All history'] as $key => $label)
            <a href="{{ route('access.index', ['show' => $key]) }}" class="px-4 py-2 rounded-xl border {{ $show === $key ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50' }}">{{ $label }}</a>
        @endforeach
    </section>

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-5 py-3 text-left font-semibold">Request</th>
                        <th class="px-5 py-3 text-left font-semibold">Customer</th>
                        <th class="px-5 py-3 text-left font-semibold">Technician</th>
                        <th class="px-5 py-3 text-left font-semibold">Status</th>
                        <th class="px-5 py-3 text-left font-semibold">Window</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($requests as $access)
                        <tr class="border-t border-slate-100 hover:bg-slate-50">
                            <td class="px-5 py-3">
                                <a href="{{ route('access.show', $access) }}" class="font-medium text-indigo-700 hover:underline">{{ $access->number }}</a>
                                <div class="text-xs text-slate-500">{{ \Illuminate\Support\Str::limit($access->reason, 70) }}</div>
                            </td>
                            <td class="px-5 py-3 text-slate-700">{{ $access->client?->name }}{{ $access->branch ? ' · ' . $access->branch->name : '' }} <span class="text-xs text-slate-500">({{ $access->environment }})</span></td>
                            <td class="px-5 py-3 text-slate-600">{{ $access->technician?->name }}</td>
                            <td class="px-5 py-3">
                                <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold {{ $access->statusBadge() }}">{{ $access->statusLabel() }}</span>
                                @if($access->needsSummary())<div class="text-xs text-rose-600 mt-1">Work summary missing</div>@endif
                            </td>
                            <td class="px-5 py-3 text-slate-600 whitespace-nowrap">
                                @if($access->expires_at){{ ($access->started_at ?? $access->decided_at)?->format('Y-m-d H:i') }} → {{ ($access->ended_at ?? $access->expires_at)->format('H:i') }}@else{{ $access->requested_minutes }} min requested @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-5 py-8 text-center text-slate-500">No requests here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3">{{ $requests->links() }}</div>
    </section>
</x-page>
