{{-- Overview: what needs someone, the licenses, recent activity, and the people and notes beside them. --}}
@php
    $attention = $page['attention'];
    $icons = ['critical' => 'stop', 'serious' => 'alert', 'warning' => 'clock', 'info' => 'target'];
    $shownLicenses = $licenses['rows']->reject(fn ($s) => in_array($s->status, ['cancelled', 'terminated'], true))->take(6);
    $latestNote = $client->notes->first();
@endphp
<div class="grid grid-cols-1 items-start gap-4 xl:grid-cols-12">
    <div class="grid min-w-0 grid-cols-1 gap-4 xl:col-span-8">
        <section class="{{ $card }}" aria-labelledby="client-attention-heading">
            <div class="flex items-baseline gap-2">
                <h2 id="client-attention-heading" class="text-sm font-semibold">Needs attention</h2>
                @if($attention['total'] > count($attention['items']))
                    <span class="ml-auto text-[13px] text-gray-600">{{ count($attention['items']) }} of {{ $attention['total'] }} shown</span>
                @endif
            </div>
            @if($attention['items'])
                <ul class="mt-2">
                    @foreach($attention['items'] as $item)
                        @php $tone = $tones[$item['severity']]; @endphp
                        <li class="grid grid-cols-[22px_minmax(0,1fr)_auto] items-start gap-2.5 border-t border-black/[.08] py-2.5 first:border-t-0 first:pt-0.5">
                            <span class="grid h-[22px] w-[22px] place-items-center rounded-md {{ $tone['wash'] }} {{ $tone['text'] }}">@include('dashboard.icon', ['name' => $icons[$item['severity']], 'stroke' => 2.2])</span>
                            <div class="min-w-0">
                                <div class="font-medium"><span class="mr-1.5 text-[11px] font-semibold uppercase tracking-[.04em] {{ $tone['text'] }}">{{ $item['label'] }}</span>{{ $item['title'] }}</div>
                                <div class="text-[13px] text-gray-600">{{ $item['meta'] }}</div>
                            </div>
                            <a href="{{ $item['url'] }}" class="{{ $link }} whitespace-nowrap pt-px">{{ $item['action'] }}<span class="sr-only">: {{ $item['title'] }}</span></a>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="mt-2 text-[13px] text-gray-600">Nothing needs attention.</p>
            @endif
        </section>

        <section class="{{ $card }}" aria-labelledby="client-licenses-heading">
            <div class="flex items-baseline gap-2">
                <h2 id="client-licenses-heading" class="text-sm font-semibold">Licenses</h2>
                <a href="{{ $tabUrl('licenses') }}" class="{{ $link }} ml-auto" @click.prevent="open('licenses')">All licenses</a>
            </div>
            @if($shownLicenses->isEmpty())
                <p class="mt-2 text-[13px] text-gray-600">{{ $licenses['rows']->isEmpty() ? 'No licenses yet.' : 'No running licenses.' }}</p>
            @else
                <div class="{{ $tableWrap }} mt-1.5">
                    <table class="{{ $table }}">
                        <thead><tr><th>Product</th><th>Covers</th><th>Ends</th><th class="!text-right">Price</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach($shownLicenses as $license)
                                @php $licenseStatus = $statuses[$license->calculated_status] ?? [ucfirst($license->calculated_status), 'off']; @endphp
                                <tr>
                                    <td>{{ $license->product?->name }}{{ $license->plan ? ' · ' . $license->plan->name : '' }}<div class="text-xs text-gray-600">{{ $terms[$license->term] ?? '' }}</div></td>
                                    <td>{{ $license->branch?->name ?? 'Whole client' }}</td>
                                    <td class="whitespace-nowrap">{{ $date($license->end_date) }}</td>
                                    <td class="whitespace-nowrap text-right tabular-nums">{{ number_format((float) $license->price, 2) }}{{ $perTerm[$license->term] ?? '' }}</td>
                                    <td>@include('dashboard.badge', ['tone' => $licenseStatus[1], 'text' => $licenseStatus[0]])</td>
                                    <td class="whitespace-nowrap text-right">
                                        @can('subscriptions.edit')
                                            <a href="{{ route('licenses.edit', $license) }}" class="{{ $link }}">{{ in_array($license->calculated_status, ['active', 'expiring', 'expired'], true) ? 'Renew' : 'Open' }}<span class="sr-only">: {{ $license->product?->name }}{{ $license->branch ? ', ' . $license->branch->name : '' }}</span></a>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="{{ $card }}" aria-labelledby="client-activity-heading">
            <div class="flex items-baseline gap-2">
                <h2 id="client-activity-heading" class="text-sm font-semibold">Recent activity</h2>
                <a href="{{ route('clients.timeline', $client) }}" class="{{ $link }} ml-auto">Full timeline</a>
            </div>
            @if($page['activity']->isEmpty())
                <p class="mt-2 text-[13px] text-gray-600">Nothing recorded yet.</p>
            @else
                <ul class="mt-2">
                    @foreach($page['activity'] as $event)
                        <li class="grid gap-0 border-t border-black/[.08] py-2 text-[13px] first:border-t-0 sm:grid-cols-[92px_minmax(0,1fr)] sm:gap-2.5">
                            <time datetime="{{ $event['at']->toIso8601String() }}" class="tabular-nums text-gray-600">{{ $event['at']->isToday() ? 'Today ' . $event['at']->format('H:i') : $day($event['at']) }}</time>
                            <div class="min-w-0 break-words">
                                <span class="mr-1.5 text-[11px] font-semibold uppercase tracking-[.04em] text-gray-600">{{ \App\Support\ClientTimeline::LABELS[$event['kind']] }}</span>@if($event['url'])<a href="{{ $event['url'] }}" class="hover:underline">{{ $event['title'] }}</a>@else{{ $event['title'] }}@endif
                                @if($event['detail'] || $event['by'])
                                    <div class="text-gray-600">{{ Str::limit((string) $event['detail'], 160) }}{{ $event['detail'] && $event['by'] ? ' · ' : '' }}{{ $event['by'] }}</div>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <div class="grid min-w-0 grid-cols-1 gap-4 xl:col-span-4">
        <section class="{{ $card }}" aria-labelledby="client-contacts-heading">
            <div class="flex items-baseline gap-2">
                <h2 id="client-contacts-heading" class="text-sm font-semibold">Contacts</h2>
                @if($client->contacts->isNotEmpty() || $user->can('clients.edit'))
                    <a href="{{ $tabUrl('people') }}" class="{{ $link }} ml-auto" @click.prevent="open('people')">{{ $client->contacts->isEmpty() ? 'Manage' : 'All ' . $client->contacts->count() }}</a>
                @endif
            </div>
            @if($client->contacts->isEmpty())
                <p class="mt-2 text-[13px] text-gray-600">No contacts yet.</p>
            @else
                <ul class="mt-2">
                    @foreach($client->contacts->take(3) as $contact)
                        <li class="border-t border-black/[.08] py-[7px] text-[13px] first:border-t-0">
                            <div class="font-medium text-gray-900">{{ $contact->name }}</div>
                            <div class="flex flex-wrap gap-x-3 gap-y-0.5 text-gray-600">
                                @if($contact->email)
                                    <a href="mailto:{{ $contact->email }}" class="inline-flex min-w-0 items-center gap-1 hover:underline"><x-heroicon-o-envelope class="h-3.5 w-3.5 shrink-0" aria-hidden="true" /><span class="break-all">{{ $contact->email }}</span></a>
                                @endif
                                @if($contact->phone)
                                    <a href="tel:{{ $contact->phone }}" class="inline-flex items-center gap-1 hover:underline"><x-heroicon-o-phone class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />{{ $contact->phone }}</a>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="{{ $card }}" aria-labelledby="client-branches-heading">
            <div class="flex items-baseline gap-2">
                <h2 id="client-branches-heading" class="text-sm font-semibold">Branches</h2>
                @if($user->can('clients.edit'))
                    <a href="{{ $tabUrl('people') }}" class="{{ $link }} ml-auto" @click.prevent="open('people')">Manage</a>
                @elseif($client->branches->isNotEmpty())
                    <a href="{{ $tabUrl('people') }}" class="{{ $link }} ml-auto" @click.prevent="open('people')">All {{ $client->branches->count() }}</a>
                @endif
            </div>
            @if($client->branches->isEmpty())
                <p class="mt-2 text-[13px] text-gray-600">No branches.</p>
            @else
                <ul class="mt-2">
                    @foreach($client->branches as $branch)
                        @php $branchLicenses = $licenses['rows']->where('branch_id', $branch->id)->count(); @endphp
                        <li class="flex items-center gap-2.5 border-t border-black/[.08] py-[7px] text-[13px] first:border-t-0">
                            <a href="{{ route('branches.show', [$client, $branch]) }}" class="min-w-0 flex-1 truncate text-blue-700 hover:underline">{{ $branch->name }}</a>
                            <span class="whitespace-nowrap text-gray-600">{{ $branchLicenses ? $branchLicenses . ' ' . Str::plural('license', $branchLicenses) : 'No license' }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="{{ $card }}" aria-labelledby="client-note-heading">
            <div class="flex items-baseline gap-2">
                <h2 id="client-note-heading" class="text-sm font-semibold">Latest note</h2>
                @can('clients.edit')
                    <a href="{{ $tabUrl('notes') }}" class="{{ $link }} ml-auto" @click.prevent="open('notes', { focus: 'note-new' })">Add note</a>
                @else
                    @if($client->notes->count() > 1)
                        <a href="{{ $tabUrl('notes') }}" class="{{ $link }} ml-auto" @click.prevent="open('notes')">All notes</a>
                    @endif
                @endcan
            </div>
            @if($latestNote)
                <div class="mt-2 text-[13px]">
                    <div class="mb-0.5 text-xs text-gray-600">{{ $latestNote->user?->name ?? 'Former user' }} · {{ $day($latestNote->created_at) }}</div>
                    <p class="whitespace-pre-line break-words">{{ Str::limit($latestNote->note, 300) }}</p>
                </div>
            @else
                <p class="mt-2 text-[13px] text-gray-600">No notes yet.</p>
            @endif
        </section>
    </div>
</div>
