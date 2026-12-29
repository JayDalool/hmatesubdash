{{-- Support: tickets (tickets.view) and live access (access.view) on the left; installations
     (installations.manage), backups (backups.view) and the database connection (credentials.view) on the right. --}}
@php
    $tickets = $page['tickets'] ?? null;
    $access = $page['access'] ?? null;
    $installations = $page['installations'] ?? null;
    $backups = $page['backups'] ?? null;
    $canCredentials = $user->can('credentials.view');
    $left = $tickets || $access;
    $right = $installations !== null || $backups || $canCredentials;
    $accessTone = ['pending' => 'warning', 'approved' => 'info', 'active' => 'good', 'closed' => 'off', 'rejected' => 'critical', 'revoked' => 'critical', 'expired' => 'off', 'cancelled' => 'off'];
    $installationTone = ['active' => 'good', 'retired' => 'off'];
@endphp
<div class="grid grid-cols-1 items-start gap-4 {{ $left && $right ? 'xl:grid-cols-12' : '' }}">
    @if($left)
        <div class="grid min-w-0 grid-cols-1 gap-4 {{ $right ? 'xl:col-span-8' : '' }}">
            @if($tickets)
                <section class="{{ $card }}" aria-labelledby="support-tickets-heading">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 id="support-tickets-heading" class="text-sm font-semibold">Tickets</h2>
                        <span class="ml-auto flex items-center gap-3">
                            @if($tickets['total'] > 0)
                                <a href="{{ route('tickets.index', ['client_id' => $client->id]) }}" class="{{ $link }}">All tickets ({{ $tickets['total'] }})</a>
                            @endif
                            @can('tickets.edit')
                                <a href="{{ route('tickets.create', ['client_id' => $client->id]) }}" class="btn-primary btn-sm">@include('dashboard.icon', ['name' => 'plus', 'class' => 'h-3.5 w-3.5'])New ticket</a>
                            @endcan
                        </span>
                    </div>
                    @if($tickets['rows']->isEmpty())
                        <p class="mt-2 text-[13px] text-gray-600">No tickets for this client.</p>
                    @else
                        <p class="mb-2 mt-0.5 text-[13px] text-gray-600">{{ $tickets['open'] }} open{{ $tickets['total'] > $tickets['rows']->count() ? ' · latest ' . $tickets['rows']->count() . ' shown' : '' }}</p>
                        <div class="{{ $tableWrap }}">
                            <table class="{{ $table }}">
                                <thead><tr><th>Ticket</th><th>Subject</th><th>Priority</th><th>Status</th><th>Opened</th></tr></thead>
                                <tbody>
                                    @foreach($tickets['rows'] as $ticket)
                                        <tr>
                                            <td class="whitespace-nowrap"><a href="{{ route('tickets.show', $ticket) }}" class="{{ $link }}">{{ $ticket->number }}</a></td>
                                            <td class="min-w-[200px] whitespace-normal">
                                                {{ $ticket->subject }}
                                                @if($ticket->isOpen() && ($ticket->priority === 'critical' || $ticket->isOverdue()))
                                                    <div class="flex flex-wrap gap-x-2.5 text-xs">
                                                        @if($ticket->priority === 'critical')
                                                            <span class="{{ $flag('critical') }}">@include('dashboard.icon', ['name' => 'stop'])Critical</span>
                                                        @endif
                                                        @if($ticket->isOverdue())
                                                            <span class="{{ $flag('serious') }}">@include('dashboard.icon', ['name' => 'clock'])Past target</span>
                                                        @endif
                                                    </div>
                                                @endif
                                            </td>
                                            <td>{{ $ticket->priorityLabel() }}</td>
                                            <td>{{ $ticket->statusLabel() }}{{ $ticket->isOpen() && ! $ticket->assigned_user_id ? ', unassigned' : '' }}</td>
                                            <td class="whitespace-nowrap">{{ $day($ticket->created_at) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            @endif

            @if($access)
                <section class="{{ $card }}" aria-labelledby="support-access-heading">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 id="support-access-heading" class="text-sm font-semibold">Live access</h2>
                        <span class="ml-auto flex items-center gap-3">
                            @if($access['rows']->isNotEmpty())
                                <a href="{{ route('access.index', ['client_id' => $client->id]) }}" class="{{ $link }}">All requests</a>
                            @endif
                            @can('access.request')
                                <a href="{{ route('access.create', ['client_id' => $client->id]) }}" class="{{ $link }}">Request access</a>
                            @endcan
                        </span>
                    </div>
                    @if($access['rows']->isEmpty())
                        <p class="mt-2 text-[13px] text-gray-600">No live-access requests for this client.</p>
                    @else
                        <ul class="mt-2">
                            @foreach($access['rows'] as $accessRequest)
                                @php
                                    $owed = $accessRequest->needsSummary();
                                    $when = match (true) {
                                        $accessRequest->status === 'active' && $accessRequest->started_at => 'since ' . ($accessRequest->started_at->isToday() ? $accessRequest->started_at->format('H:i') : $day($accessRequest->started_at)),
                                        $accessRequest->status === 'pending' => 'requested ' . $accessRequest->created_at?->diffForHumans(),
                                        (bool) $accessRequest->ended_at => 'ended ' . $day($accessRequest->ended_at),
                                        default => $day($accessRequest->created_at),
                                    };
                                @endphp
                                <li class="flex flex-wrap items-center gap-x-2.5 gap-y-1 border-t border-black/[.08] py-[7px] text-[13px] first:border-t-0">
                                    <span class="min-w-0 flex-1">
                                        <a href="{{ route('access.show', $accessRequest) }}" class="{{ $link }}">{{ $accessRequest->number }}</a>
                                        · {{ $accessRequest->environment }}{{ $accessRequest->technician ? ' · ' . $accessRequest->technician->name : '' }}
                                    </span>
                                    @if($owed)
                                        <span class="{{ $flag('warning') }} text-xs">@include('dashboard.icon', ['name' => 'clock'])Summary owed</span>
                                    @endif
                                    @include('dashboard.badge', ['tone' => $accessTone[$accessRequest->status] ?? 'off', 'text' => $accessRequest->statusLabel()])
                                    <span class="whitespace-nowrap text-gray-600">{{ $when }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endif
        </div>
    @endif

    @if($right)
        <div class="grid min-w-0 grid-cols-1 gap-4 {{ $left ? 'xl:col-span-4' : 'md:grid-cols-2 xl:grid-cols-3' }}">
            @if($installations !== null)
                <section class="{{ $card }}" aria-labelledby="support-installations-heading">
                    <div class="flex items-baseline gap-2">
                        <h2 id="support-installations-heading" class="text-sm font-semibold">Installations</h2>
                        <a href="{{ route('installations.create', ['client_id' => $client->id]) }}" class="{{ $link }} ml-auto">Add<span class="sr-only"> an installation</span></a>
                    </div>
                    @if($installations->isEmpty())
                        <p class="mt-2 text-[13px] text-gray-600">No installations recorded.</p>
                    @else
                        <ul class="mt-2">
                            @foreach($installations as $installation)
                                <li class="flex items-center gap-2.5 border-t border-black/[.08] py-[7px] text-[13px] first:border-t-0">
                                    <span class="min-w-0 flex-1 truncate"><a href="{{ route('installations.show', $installation) }}" class="{{ $link }}">{{ $installation->name }}</a>{{ $installation->environment ? ' · ' . $installation->environment : '' }}</span>
                                    @include('dashboard.badge', ['tone' => $installationTone[$installation->status] ?? 'off', 'text' => ucfirst((string) $installation->status)])
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endif

            @if($backups)
                <section class="{{ $card }}" aria-labelledby="support-backups-heading">
                    <div class="flex items-baseline gap-2">
                        <h2 id="support-backups-heading" class="text-sm font-semibold">Backups</h2>
                        <a href="{{ route('backups.index') }}" class="{{ $link }} ml-auto">All backups</a>
                    </div>
                    @if($backups['targets']->isEmpty())
                        <p class="mt-2 text-[13px] text-gray-600">No backups tracked for this client.</p>
                    @else
                        <ul class="mt-2">
                            @foreach($backups['targets'] as $row)
                                @php $tone = $tones[$healthTone[$row['health']]]; @endphp
                                <li class="flex items-center gap-2.5 border-t border-black/[.08] py-[7px] text-[13px] first:border-t-0">
                                    <a href="{{ route('backups.show', $row['target']) }}" class="{{ $link }} min-w-0 flex-1 truncate">{{ $row['target']->name }}</a>
                                    <span class="inline-flex items-center gap-1 whitespace-nowrap font-medium {{ $tone['text'] }}">@include('dashboard.icon', ['name' => $healthIcon[$row['health']]]){{ \App\Models\BackupTarget::HEALTH_LABELS[$row['health']] }}</span>
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-2.5 text-xs text-gray-600">{{ $backups['last_success'] ? 'Last good copy ' . ($backups['last_success']->isToday() ? 'today ' . $backups['last_success']->format('H:i') : $day($backups['last_success'])) : 'No good copy recorded' }}</p>
                    @endif
                </section>
            @endif

            {{-- Only users who may view credentials get this card; the password is never shown. --}}
            @if($canCredentials)
                <section class="{{ $card }}" aria-labelledby="support-db-heading" x-data="{ editing: @js($errors->hasAny(['db_host', 'db_port', 'db_name', 'db_username', 'db_password', 'link'])) }">
                    <div class="flex items-baseline gap-2">
                        <h2 id="support-db-heading" class="text-sm font-semibold">Database connection</h2>
                        @can('credentials.edit')
                            <button type="button" class="{{ $link }} ml-auto" @click="editing = ! editing" :aria-expanded="editing.toString()" aria-controls="client-db-form" x-text="editing ? 'Cancel' : 'Edit'">Edit</button>
                        @endcan
                    </div>
                    <dl class="mt-2.5 grid grid-cols-[max-content_minmax(0,1fr)] gap-x-4 gap-y-1.5 text-[13px]" x-show="! editing">
                        <dt class="text-gray-600">Host</dt><dd class="break-all">{{ $client->db_host ?: '—' }}</dd>
                        <dt class="text-gray-600">Port</dt><dd>{{ $client->db_port ?: '—' }}</dd>
                        <dt class="text-gray-600">Database</dt><dd class="break-all">{{ $client->db_name ?: '—' }}</dd>
                        <dt class="text-gray-600">User</dt><dd class="break-all">{{ $client->db_username ?: '—' }}</dd>
                        <dt class="text-gray-600">Password</dt><dd>{{ $client->db_password ? 'Saved (hidden)' : 'Not set' }}</dd>
                    </dl>
                    @can('credentials.edit')
                        <div id="client-db-form" class="mt-3" x-show="editing" x-cloak>
                            @include('components.db-credentials-form', ['entity' => $client])
                        </div>
                    @endcan
                </section>
            @endif
        </div>
    @endif
</div>
