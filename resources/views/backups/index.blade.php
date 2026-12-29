{{-- Backups. Rows from BackupController::index; the page needs backups.view, adding one backups.edit. --}}
@use('App\Support\ListPage')
<x-app-layout>
    @php
        $sub = 'mt-px block text-xs font-normal text-gray-600';
        $notes = [
            'name' => ['asc' => 'Sorted by backup', 'desc' => 'Sorted by backup, Z to A'],
            'client' => ['asc' => 'Sorted by client', 'desc' => 'Sorted by client, Z to A'],
            'success' => ['asc' => 'Oldest success first', 'desc' => 'Latest success first'],
            'followups' => ['asc' => 'Fewest open follow-ups first', 'desc' => 'Most open follow-ups first'],
        ];
        // The dashboard's colours for each health (dashboard/backups.blade.php).
        $tones = ['ok' => 'good', 'failed' => 'serious', 'outdated' => 'warning', 'not_configured' => 'off', 'unknown' => 'suspended'];
        $filters = $search !== '' || $type;
        $filtered = $filters || $view !== 'all';
        $count = collect([
            $coverage['targets'] . ' ' . Str::plural('backup', $coverage['targets']) . ' tracked',
            $coverage['at_risk'] . ' ' . ($coverage['at_risk'] === 1 ? 'needs' : 'need') . ' attention',
            $coverage['clients_without'] . ' ' . Str::plural('client', $coverage['clients_without']) . ' with no backup recorded',
            $coverage['overdue_followups'] . ' overdue ' . Str::plural('follow-up', $coverage['overdue_followups']),
        ])->implode(' · ');
    @endphp

    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        <x-flash />

        <x-list.header title="Backups" :count="$count">
            @can('backups.edit')
                <x-slot:actions>
                    <a href="{{ route('backups.create') }}" class="btn-primary">@include('dashboard.icon', ['name' => 'plus', 'class' => 'h-4 w-4'])Add backup</a>
                </x-slot:actions>
            @endcan
        </x-list.header>

        <div class="space-y-3">
            <x-list.views :views="$views" :current="$view" label="Backups by state" />

            <x-list.filters :search="$search" placeholder="Backup or client…" label="Search backups"
                            :clear="$filters ? ListPage::url(['q' => null, 'type' => null]) : null" :note="$notes[$sorting['column']][$sorting['dir']]">
                <x-list.select name="type" label="Type" any="Any type" :options="$types" :value="$type" />
            </x-list.filters>

            <x-list.table :rows="$targets" caption="Backups">
                <x-slot:head>
                    <x-list.sort column="name" label="Backup" :sorting="$sorting" />
                    <x-list.sort column="client" label="Client" :sorting="$sorting" />
                    <th scope="col">Type / schedule</th>
                    <x-list.sort column="success" label="Last success" :sorting="$sorting" />
                    <th scope="col">State</th>
                    <x-list.sort column="followups" label="Follow-ups" :sorting="$sorting" align="right" />
                </x-slot:head>

                @forelse($targets as $target)
                    @php $health = $target->health(); @endphp
                    <tr>
                        <td data-cell="main">
                            <a href="{{ route('backups.show', $target) }}" class="rounded-sm font-medium text-gray-900 hover:text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">{{ $target->name }}</a>
                        </td>
                        <td>{{ $target->client?->name }}{{ $target->branch ? ' · ' . $target->branch->name : '' }}</td>
                        <td class="max-sm:!hidden">{{ $types[$target->type] ?? $target->type }}{{ $target->schedule ? ' · ' . $target->schedule : '' }}</td>
                        <td>
                            <span class="text-gray-400 sm:hidden">Last success</span>
                            <span @class(['text-gray-400' => ! $target->last_success_at])>{{ $target->last_success_at?->format('j M Y H:i') ?? 'never' }}</span>
                        </td>
                        <td data-cell="status"><x-list.badge :tone="$tones[$health]" :text="\App\Models\BackupTarget::HEALTH_LABELS[$health]" /></td>
                        <td @class(['text-right tabular-nums', 'max-sm:!hidden' => ! $target->open_followups_count])>
                            @if($target->open_followups_count)
                                <span class="text-gray-400 sm:hidden">Open follow-ups</span>
                                {{ $target->open_followups_count }}
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-list.empty colspan="6" :clear="$filtered ? ListPage::url(['q' => null, 'type' => null, 'view' => null]) : null">
                        @if(! $filtered)
                            No backups recorded yet.
                        @elseif($search !== '')
                            No backups match “{{ $search }}”{{ $view !== 'all' || $type ? ' with these filters' : '' }}.
                        @else
                            No backups match these filters.
                        @endif
                    </x-list.empty>
                @endforelse
            </x-list.table>

            <p class="text-xs text-gray-600">A backup is out of date when its last success is older than its expected interval plus {{ config('backups.grace_hours') }} hours.</p>
        </div>
    </div>
</x-app-layout>
