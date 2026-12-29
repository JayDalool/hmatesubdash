{{-- Leads: the open ones by default, then those with a follow-up due and each stage. Rows from
     LeadController::index. --}}
@use('App\Support\ListPage')
@use('App\Support\Money')
<x-app-layout>
    @php
        $date = fn ($date) => $date->format('j M Y');
        $days = fn (int $n) => match (true) { $n === 0 => 'today', $n === 1 => 'in 1 day', $n > 1 => "in {$n} days", $n === -1 => '1 day ago', default => abs($n) . ' days ago' };
        $sub = 'mt-px block text-xs font-normal text-gray-600';
        $tones = ['new' => 'info', 'contacted' => 'suspended', 'negotiation' => 'violet', 'follow_up' => 'warning', 'won' => 'good', 'lost' => 'off'];
        $notes = [
            'followup' => ['asc' => 'Soonest follow-up first', 'desc' => 'Latest follow-up first'],
            'company' => ['asc' => 'Sorted by company', 'desc' => 'Sorted by company, Z to A'],
            'value' => ['desc' => 'Highest expected value first', 'asc' => 'Lowest expected value first'],
        ];
        [$open, $due] = [$views['open'][1], $views['due'][1]];
        // The expected value is for the leads in the view: the open pipeline by default.
        $expected = ($view === 'open' ? '' : $views[$view][0] . ': ') . Money::formatTotals($value) . ' expected';
        $filters = $search !== '' || $owner || $source;
        $empty = ['open' => 'No open leads.', 'due' => 'No follow-ups are due.'];
    @endphp

    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        <x-flash />

        <x-list.header title="Leads" :count="$open . ' open ' . Str::plural('lead', $open) . ' · ' . $due . ' ' . Str::plural('follow-up', $due) . ' due · ' . $expected">
            @can('leads.edit')
                <x-slot:actions>
                    <a href="{{ route('leads.create') }}" class="btn-primary">@include('dashboard.icon', ['name' => 'plus', 'class' => 'h-4 w-4'])Add lead</a>
                </x-slot:actions>
            @endcan
        </x-list.header>

        <div class="space-y-3">
            <x-list.views :views="$views" :current="$view" label="Leads by stage" />

            <x-list.filters :search="$search" placeholder="Company, contact, email or phone…" label="Search leads"
                            :clear="$filters ? ListPage::url(['q' => null, 'owner' => null, 'source' => null]) : null" :note="$notes[$sorting['column']][$sorting['dir']]">
                <x-list.select name="owner" label="Owner" any="Any owner" :options="$staff->pluck('name', 'id')" :value="$owner" />
                @if($sources->isNotEmpty())
                    <x-list.select name="source" label="Source" any="Any source" :options="$sources->combine($sources)" :value="$source" />
                @endif
            </x-list.filters>

            <x-list.table :rows="$leads" caption="Leads">
                <x-slot:head>
                    <x-list.sort column="company" label="Lead" :sorting="$sorting" />
                    <th scope="col">Stage</th>
                    <th scope="col">Interested in</th>
                    <x-list.sort column="value" label="Expected value" :sorting="$sorting" align="right" />
                    <th scope="col">Owner</th>
                    <x-list.sort column="followup" label="Next follow-up" :sorting="$sorting" />
                </x-slot:head>

                @forelse($leads as $lead)
                    @php
                        $about = collect([$lead->contact_name, $lead->source])->filter()->implode(' · ');
                        $dueNow = $lead->isFollowUpDue();
                    @endphp
                    <tr>
                        <td data-cell="main">
                            <a href="{{ route('leads.show', $lead) }}" class="rounded-sm font-medium text-gray-900 hover:text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">{{ $lead->company_name }}</a>
                            @if($about !== '')
                                <span class="{{ $sub }}">{{ $about }}</span>
                            @endif
                        </td>
                        <td data-cell="status"><x-list.badge :tone="$tones[$lead->stage] ?? 'off'" :text="$lead->stageLabel()" /></td>
                        <td @class(['max-sm:!hidden' => ! $lead->product])>{{ $lead->product?->name ?? '—' }}</td>
                        <td @class(['text-right tabular-nums', 'max-sm:!hidden' => $lead->expected_value === null])>
                            @if($lead->expected_value !== null)
                                {{ Money::format($lead->expected_value, $lead->currency) }}
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        <td @class(['max-sm:!hidden' => ! $lead->owner])>
                            @if($lead->owner)
                                <span class="text-gray-400 sm:hidden">Owner</span>
                                {{ $lead->owner->name }}
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        <td @class(['max-sm:!hidden' => ! $lead->next_follow_up_on])>
                            @if($lead->next_follow_up_on)
                                <span class="text-gray-400 sm:hidden">Follow up</span>
                                <span @class(['font-medium text-[#a32222]' => $dueNow])>{{ $date($lead->next_follow_up_on) }}</span>
                                @if($lead->isOpen())
                                    <span @class(['mt-px block text-xs max-sm:inline', 'font-medium text-[#a32222]' => $dueNow, 'text-gray-600' => ! $dueNow])><span class="text-gray-600 sm:hidden" aria-hidden="true">· </span>{{ $days((int) today()->diffInDays($lead->next_follow_up_on, false)) }}</span>
                                @endif
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-list.empty colspan="6" :clear="$filters ? ListPage::url(['q' => null, 'owner' => null, 'source' => null]) : null">
                        @if(! $filters)
                            {{ $empty[$view] ?? 'No leads at ' . $views[$view][0] . '.' }}
                        @elseif($search !== '')
                            No leads match “{{ $search }}”{{ $owner || $source ? ' with these filters' : '' }} in this view.
                        @else
                            No leads match these filters in this view.
                        @endif
                    </x-list.empty>
                @endforelse
            </x-list.table>
        </div>
    </div>
</x-app-layout>
