<x-page eyebrow="Technical" title="Backups" :subtitle="'A backup is out of date when its last success is older than its expected interval plus ' . config('backups.grace_hours') . ' hours.'">
    @can('backups.edit')
        <x-slot name="actions">
            <a href="{{ route('backups.create') }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">+ Add backup</a>
        </x-slot>
    @endcan

    <section class="grid grid-cols-2 xl:grid-cols-5 gap-4">
        @foreach([
            ['Backups tracked', $coverage['targets'], false],
            ['OK', $coverage['ok'], false],
            ['Need attention', $coverage['at_risk'], $coverage['at_risk'] > 0],
            ['Clients with no backup recorded', $coverage['clients_without'], $coverage['clients_without'] > 0],
            ['Overdue follow-ups', $coverage['overdue_followups'], $coverage['overdue_followups'] > 0],
        ] as [$label, $value, $alert])
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
                <p class="text-sm text-slate-500">{{ $label }}</p>
                <p class="mt-2 text-2xl font-bold {{ $alert ? 'text-rose-600' : 'text-slate-900' }}">{{ $value }}</p>
            </div>
        @endforeach
    </section>

    <section class="flex gap-2 text-sm">
        @foreach(['all' => 'All', 'at_risk' => 'Need attention'] as $key => $label)
            <a href="{{ route('backups.index', ['show' => $key]) }}" class="px-4 py-2 rounded-xl border {{ $show === $key ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50' }}">{{ $label }}</a>
        @endforeach
    </section>

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-5 py-3 text-left font-semibold">Backup</th>
                        <th class="px-5 py-3 text-left font-semibold">Client</th>
                        <th class="px-5 py-3 text-left font-semibold">Type / schedule</th>
                        <th class="px-5 py-3 text-left font-semibold">Last success</th>
                        <th class="px-5 py-3 text-left font-semibold">State</th>
                        <th class="px-5 py-3 text-left font-semibold">Follow-ups</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($targets as $target)
                        <tr class="border-t border-slate-100 hover:bg-slate-50">
                            <td class="px-5 py-3"><a href="{{ route('backups.show', $target) }}" class="font-medium text-indigo-700 hover:underline">{{ $target->name }}</a></td>
                            <td class="px-5 py-3 text-slate-700">{{ $target->client?->name }}{{ $target->branch ? ' · ' . $target->branch->name : '' }}</td>
                            <td class="px-5 py-3 text-slate-600">{{ config('backups.types.' . $target->type) }}{{ $target->schedule ? ' · ' . $target->schedule : '' }}</td>
                            <td class="px-5 py-3 text-slate-600 whitespace-nowrap">{{ $target->last_success_at?->format('Y-m-d H:i') ?? 'never' }}</td>
                            <td class="px-5 py-3"><span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold {{ $target->healthBadge() }}">{{ $target->healthLabel() }}</span></td>
                            <td class="px-5 py-3 text-slate-600">{{ $target->open_followups_count ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-8 text-center text-slate-500">Nothing to show.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-page>
