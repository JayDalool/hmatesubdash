{{-- Quotations. Rows from QuotationController::index; a draft or sent quotation past its valid-until date reads
     Expired (Quotation::statusLabel). --}}
@use('App\Support\ListPage')
@use('App\Support\Money')
<x-app-layout>
    @php
        $date = fn ($date) => $date->format('j M Y');
        $days = fn (int $n) => match (true) { $n === 0 => 'today', $n === 1 => 'in 1 day', $n > 1 => "in {$n} days", $n === -1 => '1 day ago', default => abs($n) . ' days ago' };
        $sub = 'mt-px block text-xs font-normal text-gray-600';
        $tones = ['draft' => 'suspended', 'sent' => 'info', 'accepted' => 'good', 'rejected' => 'off'];
        $notes = [
            'issued' => ['desc' => 'Latest issued first', 'asc' => 'Earliest issued first'],
            'client' => ['asc' => 'Sorted by client', 'desc' => 'Sorted by client, Z to A'],
            'valid' => ['asc' => 'Soonest valid-until first', 'desc' => 'Latest valid-until first'],
        ];
        $total = $views['all'][1];
        $filters = $search !== '' || $client;
        $filtered = $filters || $view !== 'all';
    @endphp

    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        {{-- A deleted quotation comes back here. --}}
        <x-flash />

        <x-list.header title="Quotations" :count="$total . ' ' . Str::plural('quotation', $total) . ' · ' . $views['sent'][1] . ' sent · ' . $views['expired'][1] . ' expired'">
            @can('commercial.edit')
                <x-slot:actions>
                    <a href="{{ route('quotations.create') }}" class="btn-primary">@include('dashboard.icon', ['name' => 'plus', 'class' => 'h-4 w-4'])New quotation</a>
                </x-slot:actions>
            @endcan
        </x-list.header>

        <div class="space-y-3">
            <x-list.views :views="$views" :current="$view" label="Quotations by status" />

            <x-list.filters :search="$search" placeholder="Number or client…" label="Search quotations"
                            :clear="$filters ? ListPage::url(['q' => null, 'client_id' => null]) : null" :note="$notes[$sorting['column']][$sorting['dir']]">
                <x-list.select name="client_id" label="Client" any="Any client" :options="$clients" :value="$client" />
            </x-list.filters>

            <x-list.table :rows="$quotations" caption="Quotations">
                <x-slot:head>
                    <x-list.sort column="issued" label="Quotation" :sorting="$sorting" />
                    <x-list.sort column="client" label="Client" :sorting="$sorting" />
                    <x-list.sort column="valid" label="Valid until" :sorting="$sorting" />
                    <th scope="col" class="!text-right">Total</th>
                    <th scope="col">Status</th>
                </x-slot:head>

                @forelse($quotations as $quotation)
                    @php $expired = $quotation->isExpired(); @endphp
                    <tr>
                        <td data-cell="main">
                            <a href="{{ route('quotations.show', $quotation) }}" class="rounded-sm font-medium text-gray-900 hover:text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">{{ $quotation->number }}</a>
                            <span class="{{ $sub }}">Issued {{ $date($quotation->issue_date) }}</span>
                        </td>
                        <td>{{ $quotation->client?->name }}</td>
                        <td @class(['max-sm:!hidden' => ! $quotation->valid_until])>
                            @if($quotation->valid_until)
                                <span class="text-gray-400 sm:hidden">Valid until</span>
                                {{ $date($quotation->valid_until) }}
                                {{-- How long is left, while it can still be accepted. --}}
                                @if($quotation->isEditable())
                                    <span @class(['mt-px block text-xs max-sm:inline', 'font-medium text-[#7a5200]' => $expired, 'text-gray-600' => ! $expired])><span class="text-gray-600 sm:hidden" aria-hidden="true">· </span>{{ $days((int) today()->diffInDays($quotation->valid_until, false)) }}</span>
                                @endif
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        <td class="text-right tabular-nums">{{ Money::format($quotation->total(), $quotation->currency) }}</td>
                        <td data-cell="status">
                            <x-list.badge :tone="$expired ? 'warning' : ($tones[$quotation->status] ?? 'off')" :text="$quotation->statusLabel()" />
                        </td>
                    </tr>
                @empty
                    <x-list.empty colspan="5" :clear="$filtered ? ListPage::url(['q' => null, 'client_id' => null, 'view' => null]) : null">
                        @if(! $filtered)
                            No quotations yet.
                        @elseif($search !== '')
                            No quotations match “{{ $search }}”{{ $view !== 'all' || $client ? ' with these filters' : '' }}.
                        @else
                            No quotations match these filters.
                        @endif
                    </x-list.empty>
                @endforelse
            </x-list.table>
        </div>
    </div>
</x-app-layout>
