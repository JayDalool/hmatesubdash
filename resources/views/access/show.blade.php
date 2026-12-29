@php
    $me = auth()->user();
    $canDecide = $access->status === 'pending' && $me->can('access.approve') && ! in_array($me->id, [$access->requested_by_user_id, $access->technician_user_id], true);
    $isTechnician = $me->id === $access->technician_user_id;
    // A tampered request can post a list (follow_up[]=x); old() gives it back, which is no text to show.
    $oldStr = fn (string $key, $default = null) => is_scalar($v = old($key, $default)) ? (string) $v : '';
@endphp
<x-page eyebrow="Live access" :title="$access->number . ' · ' . $access->client->name" :subtitle="$access->statusLabel() . ($access->isLive() ? ' until ' . $access->expires_at->format('Y-m-d H:i') : '')">
    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
        <div class="xl:col-span-2 space-y-4">
            <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5 text-sm space-y-3">
                <dl class="grid grid-cols-1 sm:grid-cols-3 gap-y-2">
                    <dt class="text-slate-500">Customer</dt><dd class="sm:col-span-2">{{ $access->client->name }}{{ $access->branch ? ' · ' . $access->branch->name : '' }}</dd>
                    <dt class="text-slate-500">Environment</dt><dd class="sm:col-span-2">{{ ucfirst($access->environment) }}{{ $access->installation ? ' · ' . $access->installation->name : '' }}</dd>
                    <dt class="text-slate-500">Ticket</dt><dd class="sm:col-span-2">@if($access->ticket)@can('tickets.view')<a href="{{ route('tickets.show', $access->ticket) }}" class="text-blue-700 hover:underline">{{ $access->ticket->number }}</a>@else{{ $access->ticket->number }}@endcan · {{ $access->ticket->subject }}@else — @endif</dd>
                    <dt class="text-slate-500">Requested by</dt><dd class="sm:col-span-2">{{ $access->requester->name }} · {{ $access->created_at->format('Y-m-d H:i') }}</dd>
                    <dt class="text-slate-500">Technician</dt><dd class="sm:col-span-2">{{ $access->technician->name }}</dd>
                    <dt class="text-slate-500">Requested</dt><dd class="sm:col-span-2">{{ $access->requested_minutes }} minutes</dd>
                    <dt class="text-slate-500">Reason</dt><dd class="sm:col-span-2 whitespace-pre-line">{{ $access->reason }}</dd>
                    <dt class="text-slate-500">Scope</dt><dd class="sm:col-span-2 whitespace-pre-line">{{ $access->scope }}</dd>
                    @if($access->approver)
                        <dt class="text-slate-500">Decision</dt><dd class="sm:col-span-2">{{ $access->status === 'rejected' ? 'Rejected' : 'Approved for ' . $access->approved_minutes . ' minutes' }} by {{ $access->approver->name }} · {{ $access->decided_at->format('Y-m-d H:i') }}@if($access->decision_note)<br><span class="text-slate-600">{{ $access->decision_note }}</span>@endif</dd>
                    @endif
                    @if($access->started_at)
                        <dt class="text-slate-500">Session</dt><dd class="sm:col-span-2">{{ $access->started_at->format('Y-m-d H:i') }} → {{ $access->ended_at?->format('Y-m-d H:i') ?? 'ongoing' }}{{ $access->durationMinutes() !== null ? ' (' . $access->durationMinutes() . ' min)' : '' }}</dd>
                    @endif
                    @if($access->end_reason)
                        <dt class="text-slate-500">Ended</dt><dd class="sm:col-span-2">{{ $access->endedBy?->name }}: {{ $access->end_reason }}</dd>
                    @endif
                </dl>
            </section>

            @if($access->work_performed)
                <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5 text-sm space-y-2">
                    <h2 class="text-lg font-semibold text-slate-900">Work summary</h2>
                    <p><span class="text-slate-500">Work performed:</span> <span class="whitespace-pre-line">{{ $access->work_performed }}</span></p>
                    <p><span class="text-slate-500">Actions taken:</span> <span class="whitespace-pre-line">{{ $access->actions_taken }}</span></p>
                    <p><span class="text-slate-500">Outcome:</span> {{ \App\Models\AccessRequest::OUTCOMES[$access->outcome] ?? $access->outcome }}</p>
                    @if($access->follow_up)<p><span class="text-slate-500">Follow-up:</span> {{ $access->follow_up }}</p>@endif
                </section>
            @endif

            <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
                <h2 class="text-lg font-semibold text-slate-900 mb-3">Audit trail</h2>
                <ol class="space-y-2 text-sm">
                    @foreach($history as $event)
                        <li class="flex flex-wrap gap-x-2"><span class="text-slate-500">{{ $event->created_at->format('Y-m-d H:i') }}</span><span class="text-slate-800">{{ $event->description }}</span><span class="text-slate-500">· {{ $event->causer?->name ?? 'System' }}</span></li>
                    @endforeach
                </ol>
            </section>
        </div>

        <aside class="space-y-4">
            <p><span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold {{ $access->statusBadge() }}">{{ $access->statusLabel() }}</span></p>

            @if($canDecide)
                <form method="POST" action="{{ route('access.decide', $access) }}" class="form-card space-y-3" x-data="{ decision: 'approve' }">
                    @csrf
                    <h2 class="text-lg font-semibold text-slate-900">Decision</h2>
                    <div class="flex gap-4 text-sm">
                        <label class="inline-flex items-center gap-2"><input type="radio" name="decision" value="approve" x-model="decision"> Approve</label>
                        <label class="inline-flex items-center gap-2"><input type="radio" name="decision" value="reject" x-model="decision"> Reject</label>
                    </div>
                    <div x-show="decision === 'approve'">
                        <label class="form-label" for="approved_minutes">Minutes granted (up to {{ $access->requested_minutes }})</label>
                        <input id="approved_minutes" type="number" min="15" max="{{ $access->requested_minutes }}" name="approved_minutes" value="{{ $oldStr('approved_minutes', $access->requested_minutes) }}" class="input">
                    </div>
                    <div>
                        <label class="form-label" for="decision_note">Note <span x-show="decision === 'reject'" style="display:none">(required)</span></label>
                        <input id="decision_note" type="text" name="decision_note" class="input" maxlength="2000">
                    </div>
                    <div>
                        <label class="form-label" for="decide-password">Your password</label>
                        <input id="decide-password" type="password" name="password" class="input" autocomplete="current-password" required>
                    </div>
                    <button class="btn-primary w-full">Save decision</button>
                </form>
            @elseif($access->status === 'pending' && $me->can('access.approve'))
                <p class="text-sm text-slate-500">You made this request or will carry it out, so another administrator must decide it.</p>
            @endif

            @if($isTechnician && $access->status === 'approved' && $access->isLive())
                <form method="POST" action="{{ route('access.start', $access) }}" class="form-card space-y-2 text-sm">
                    @csrf
                    <p>Approved until {{ $access->expires_at->format('Y-m-d H:i') }}. Start the session when you connect.</p>
                    <button class="btn-success w-full">Start session</button>
                </form>
            @endif

            @if($isTechnician && ($access->status === 'active' || $access->needsSummary()))
                <form method="POST" action="{{ route('access.close', $access) }}" class="form-card space-y-3">
                    @csrf
                    <h2 class="text-lg font-semibold text-slate-900">{{ $access->status === 'active' ? 'Close session' : 'Work summary (owed)' }}</h2>
                    <div><label class="form-label" for="work_performed">Work performed</label><textarea id="work_performed" name="work_performed" rows="3" class="textarea-modern" required>{{ $oldStr('work_performed') }}</textarea></div>
                    <div><label class="form-label" for="actions_taken">Actions taken</label><textarea id="actions_taken" name="actions_taken" rows="3" class="textarea-modern" required>{{ $oldStr('actions_taken') }}</textarea></div>
                    <div>
                        <label class="form-label" for="outcome">Outcome</label>
                        <select id="outcome" name="outcome" class="input">
                            @foreach(\App\Models\AccessRequest::OUTCOMES as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div><label class="form-label" for="follow_up">Follow-up needed</label><input id="follow_up" type="text" name="follow_up" class="input" value="{{ $oldStr('follow_up') }}"></div>
                    <button class="btn-primary w-full">{{ $access->status === 'active' ? 'Close session' : 'Save summary' }}</button>
                </form>
            @endif

            @if(in_array($access->status, \App\Models\AccessRequest::LIVE, true) && $me->can('access.approve'))
                <form method="POST" action="{{ route('access.revoke', $access) }}" class="bg-rose-50 rounded-2xl border border-rose-200 p-5 space-y-3">
                    @csrf
                    <h2 class="font-semibold text-rose-800">Revoke now</h2>
                    <input type="text" name="end_reason" class="input" placeholder="Reason" required aria-label="Reason for revoking">
                    <input type="password" name="password" class="input" placeholder="Your password" autocomplete="current-password" required aria-label="Your password">
                    <button class="btn-danger w-full">Revoke access</button>
                </form>
            @endif

            @if($access->status === 'pending' && $me->id === $access->requested_by_user_id)
                <form method="POST" action="{{ route('access.cancel', $access) }}">
                    @csrf
                    <button class="text-sm text-rose-600 hover:underline">Cancel request</button>
                </form>
            @endif
        </aside>
    </div>
</x-page>
