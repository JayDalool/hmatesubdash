@php $canEdit = auth()->user()->can('backups.edit'); @endphp
<x-page eyebrow="Backup" :title="$target->name" :subtitle="$target->client->name . ($target->branch ? ' · ' . $target->branch->name : '') . ' · ' . config('backups.types.' . $target->type) . ($target->schedule ? ' · ' . $target->schedule : '')">
    <x-slot name="actions">
        <a href="{{ route('clients.show', $target->client) }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">Client</a>
        @if($canEdit)<a href="{{ route('backups.edit', $target) }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">Edit</a>@endif
    </x-slot>

    <section class="grid grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5"><p class="text-sm text-slate-500">State</p><p class="mt-2"><span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold {{ $target->healthBadge() }}">{{ $target->healthLabel() }}</span></p></div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5"><p class="text-sm text-slate-500">Last success</p><p class="mt-2 font-semibold text-slate-900">{{ $target->last_success_at?->format('Y-m-d H:i') ?? 'never' }}</p></div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5"><p class="text-sm text-slate-500">Expected every</p><p class="mt-2 font-semibold text-slate-900">{{ $target->expected_every_hours }} h</p></div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5"><p class="text-sm text-slate-500">Location / capacity</p><p class="mt-2 font-semibold text-slate-900 break-words">{{ $target->location ?? '—' }}{{ $target->capacity_gb ? ' · ' . $target->capacity_gb . ' GB' : '' }}</p></div>
    </section>

    @if($canEdit)
        <section class="grid grid-cols-1 xl:grid-cols-2 gap-4">
            <form method="POST" action="{{ route('backups.record', $target) }}" class="form-card grid grid-cols-1 md:grid-cols-2 gap-3">
                @csrf
                <h2 class="md:col-span-2 text-lg font-semibold text-slate-900">Record a result</h2>
                <div>
                    <label class="form-label" for="r-status">Status</label>
                    <select id="r-status" name="status" class="input">
                        @foreach(config('backups.statuses') as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="r-last">Last successful backup</label>
                    <input id="r-last" type="datetime-local" name="last_success_at" class="input">
                </div>
                <div class="md:col-span-2">
                    <label class="form-label" for="r-note">Note</label>
                    <input id="r-note" type="text" name="note" class="input" maxlength="2000">
                </div>
                <div class="md:col-span-2 flex justify-end"><button class="btn-primary">Save result</button></div>
            </form>
            <form method="POST" action="{{ route('backups.followups.store', $target) }}" class="form-card grid grid-cols-1 md:grid-cols-2 gap-3">
                @csrf
                <h2 class="md:col-span-2 text-lg font-semibold text-slate-900">Add a follow-up</h2>
                <div class="md:col-span-2">
                    <label class="form-label" for="f-action">Action</label>
                    <input id="f-action" type="text" name="action" class="input" placeholder="e.g. Replace the full NAS disk" required>
                </div>
                <div>
                    <label class="form-label" for="f-user">Responsible</label>
                    <select id="f-user" name="assigned_user_id" class="input">
                        <option value="">—</option>
                        @foreach($staff as $user)
                            <option value="{{ $user->id }}">{{ $user->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="f-due">Target date</label>
                    <input id="f-due" type="date" name="due_date" class="input">
                </div>
                <div class="md:col-span-2 flex justify-end"><button class="btn-secondary">Add follow-up</button></div>
            </form>
        </section>
    @endif

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5 space-y-3">
        <h2 class="text-lg font-semibold text-slate-900">Follow-ups</h2>
        @forelse($target->followups as $followup)
            <div class="border border-slate-200 rounded-xl p-3 text-sm {{ $followup->resolved_at ? 'bg-slate-50' : '' }}">
                <div class="flex flex-wrap justify-between gap-2">
                    <span class="font-medium text-slate-900">{{ $followup->action }}</span>
                    <span class="{{ $followup->isOverdue() ? 'text-rose-600 font-semibold' : 'text-slate-500' }}">
                        {{ $followup->assignee?->name ?? 'Unassigned' }} · {{ $followup->due_date ? 'due ' . $followup->due_date->format('Y-m-d') : 'no date' }}{{ $followup->isOverdue() ? ' · overdue' : '' }}{{ $followup->resolved_at ? ' · resolved ' . $followup->resolved_at->format('Y-m-d') : '' }}
                    </span>
                </div>
                @if($followup->resolution_note)<p class="mt-1 text-slate-600">{{ $followup->resolution_note }}</p>@endif
                @if($canEdit && ! $followup->resolved_at)
                    <form method="POST" action="{{ route('backup-followups.resolve', $followup) }}" class="mt-2 flex gap-2">
                        @csrf
                        <input type="text" name="resolution_note" class="input" placeholder="What was done" required aria-label="Resolution note">
                        <button class="btn-secondary whitespace-nowrap">Mark resolved</button>
                    </form>
                @endif
            </div>
        @empty
            <p class="text-sm text-slate-500">No follow-ups.</p>
        @endforelse
    </section>

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200"><h2 class="text-lg font-semibold text-slate-900">Status history</h2></div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-5 py-3 text-left font-semibold">Checked</th>
                        <th class="px-5 py-3 text-left font-semibold">Status</th>
                        <th class="px-5 py-3 text-left font-semibold">Last success</th>
                        <th class="px-5 py-3 text-left font-semibold">Source</th>
                        <th class="px-5 py-3 text-left font-semibold">Note</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($target->checks as $check)
                        <tr class="border-t border-slate-100">
                            <td class="px-5 py-3 text-slate-600 whitespace-nowrap">{{ $check->checked_at->format('Y-m-d H:i') }}</td>
                            <td class="px-5 py-3">{{ config('backups.statuses.' . $check->status, $check->status) }}</td>
                            <td class="px-5 py-3 text-slate-600 whitespace-nowrap">{{ $check->last_success_at?->format('Y-m-d H:i') ?? '—' }}</td>
                            <td class="px-5 py-3 text-slate-600">{{ $check->source === 'api' ? 'H-Mate' : ($check->user?->name ?? 'Staff') }}</td>
                            <td class="px-5 py-3 text-slate-600">{{ $check->note ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</x-page>
