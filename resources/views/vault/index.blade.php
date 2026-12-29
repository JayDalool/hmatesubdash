{{-- The credential vault. Rows from VaultController::index, without the secret; the page needs
     credentials.view. Secrets are read only through Reveal (vault.reveal, password check, logged). --}}
@use('App\Models\VaultCredential')
@use('App\Support\ListPage')
<x-app-layout>
    @php
        $canEdit = auth()->user()->can('credentials.edit');
        $canReveal = auth()->user()->can('vault.reveal');
        $sub = 'mt-px block text-xs font-normal text-gray-600';
        $link = 'rounded-sm text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600';
        $notes = [
            'label' => ['asc' => 'Sorted by credential', 'desc' => 'Sorted by credential, Z to A'],
            'client' => ['asc' => 'Sorted by client', 'desc' => 'Sorted by client, Z to A'],
            'changed' => ['asc' => 'Oldest secret first', 'desc' => 'Latest changed secret first'],
        ];
        $total = $credentials->total();
        $filters = $search !== '' || $kind || $client;
        $columns = 5 + ($canReveal ? 1 : 0);
    @endphp

    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        <x-flash />

        <x-list.header title="Credential vault" :count="$total . ' ' . Str::plural('credential', $total)">
            @if($canEdit)
                <x-slot:actions>
                    <a href="{{ route('vault.create', array_filter(['client_id' => $client])) }}" class="btn-primary">@include('dashboard.icon', ['name' => 'plus', 'class' => 'h-4 w-4'])Add credential</a>
                </x-slot:actions>
            @endif
        </x-list.header>

        <div class="space-y-3">
            <x-list.filters :search="$search" placeholder="Label, host or client…" label="Search credentials"
                            :clear="$filters ? ListPage::url(['q' => null, 'kind' => null, 'client_id' => null]) : null" :note="$notes[$sorting['column']][$sorting['dir']]">
                <x-list.select name="kind" label="Kind" any="Any kind" :options="VaultCredential::KINDS" :value="$kind" />
                {{-- Only when a save or a link asks for one client; the search covers the rest. --}}
                @if($client)
                    <x-list.select name="client_id" label="Client" any="Any client" :options="$clients" :value="$client" />
                @endif
            </x-list.filters>

            <x-list.table :rows="$credentials" caption="Stored credentials">
                <x-slot:head>
                    <x-list.sort column="label" label="Credential" :sorting="$sorting" />
                    <x-list.sort column="client" label="Client" :sorting="$sorting" />
                    <th scope="col">Username / host</th>
                    <th scope="col">Secret</th>
                    <x-list.sort column="changed" label="Changed" :sorting="$sorting" />
                    @if($canReveal)
                        <th scope="col"><span class="sr-only">Action</span></th>
                    @endif
                </x-slot:head>

                @forelse($credentials as $credential)
                    <tr>
                        <td data-cell="main">
                            {{-- Without credentials.edit there is no page to open: the row is the record. --}}
                            @if($canEdit)
                                <a href="{{ route('vault.edit', $credential) }}" class="rounded-sm font-medium text-gray-900 hover:text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">{{ $credential->label }}</a>
                            @else
                                <span class="font-medium">{{ $credential->label }}</span>
                            @endif
                            <span class="{{ $sub }}">{{ $credential->kindLabel() }}{{ $credential->installation ? ' · ' . $credential->installation->name : '' }}</span>
                        </td>
                        <td>{{ $credential->client?->name }}{{ $credential->branch ? ' · ' . $credential->branch->name : '' }}</td>
                        <td @class(['max-sm:break-all', 'max-sm:!hidden' => ! $credential->username && ! $credential->host])>
                            {{ collect([$credential->username, $credential->host])->filter()->implode(' @ ') ?: '—' }}
                        </td>
                        <td class="tracking-widest text-gray-400 max-sm:!hidden"><span aria-hidden="true">••••••••</span><span class="sr-only">Hidden</span></td>
                        <td @class(['max-sm:!hidden' => ! $credential->secret_changed_at])>
                            <span class="text-gray-400 sm:hidden">Changed</span>
                            {{ $credential->secret_changed_at?->format('j M Y') ?? '—' }}
                        </td>
                        {{-- On phones Reveal shares the first line with the label (the list's status place). --}}
                        @if($canReveal)
                            <td data-cell="status" class="w-px text-right">
                                <a href="{{ route('vault.reveal', $credential) }}" class="{{ $link }}">Reveal<span class="sr-only">: {{ $credential->label }}</span></a>
                            </td>
                        @endif
                    </tr>
                @empty
                    <x-list.empty :colspan="$columns" :clear="$filters ? ListPage::url(['q' => null, 'kind' => null, 'client_id' => null]) : null">
                        @if(! $filters)
                            No credentials stored.
                        @elseif($search !== '')
                            No credentials match “{{ $search }}”{{ $kind || $client ? ' with these filters' : '' }}.
                        @else
                            No credentials match these filters.
                        @endif
                    </x-list.empty>
                @endforelse
            </x-list.table>

            <p class="text-xs text-gray-600">Passwords and keys are encrypted and never shown in lists. Revealing one asks for your password again and is logged.</p>
        </div>
    </div>
</x-app-layout>
