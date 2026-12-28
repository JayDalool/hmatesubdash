@php
    $canEdit = auth()->user()->can('tickets.edit');
    $syncs = $ticket->syncsToHmate();
@endphp
<x-page eyebrow="Ticket {{ $ticket->number }}" :title="$ticket->subject"
        :subtitle="$ticket->client->name . ($ticket->branch ? ' · ' . $ticket->branch->name : '') . ' · received ' . $ticket->created_at->format('Y-m-d H:i') . ($ticket->source === 'hmate' ? ' from H-Mate' : ' (logged by staff)')">
    <x-slot name="actions">
        <a href="{{ route('clients.show', $ticket->client) }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">Client</a>
        @can('access.request')
            <a href="{{ route('access.create', ['ticket_id' => $ticket->id]) }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">Request live access</a>
        @endcan
        <a href="{{ route('tickets.index') }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">All tickets</a>
    </x-slot>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 items-start">
        <div class="xl:col-span-2 space-y-4">
            @foreach($ticket->messages as $message)
                @php
                    $tone = $message->is_internal ? 'border-amber-200 bg-amber-50' : ($message->author_type === 'staff' ? 'border-indigo-200 bg-indigo-50' : 'border-slate-200 bg-white');
                @endphp
                <article class="rounded-2xl border {{ $tone }} p-4 shadow-sm">
                    <header class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500 mb-2">
                        <span class="font-semibold text-slate-800">
                            {{ $message->authorLabel() }}
                            <span class="font-normal text-slate-500">· {{ $message->is_internal ? 'internal note' : ($message->author_type === 'staff' ? 'JCT' : 'customer') }}</span>
                        </span>
                        <time datetime="{{ $message->created_at->toIso8601String() }}">{{ $message->created_at->format('Y-m-d H:i') }}</time>
                    </header>
                    <div class="text-sm text-slate-800 whitespace-pre-line break-words">{{ $message->body }}</div>
                    @if($message->attachments->isNotEmpty())
                        <ul class="mt-3 flex flex-wrap gap-2 text-xs">
                            @foreach($message->attachments as $attachment)
                                <li><a href="{{ route('attachments.download', $attachment) }}" class="inline-flex items-center px-2.5 py-1 rounded-lg bg-white border border-slate-200 text-indigo-700 hover:underline">{{ $attachment->original_name }}</a></li>
                            @endforeach
                        </ul>
                    @endif
                </article>
            @endforeach

            @if($canEdit)
                <form method="POST" action="{{ route('tickets.reply', $ticket) }}" enctype="multipart/form-data" class="form-card space-y-3" x-data="{ internal: {{ old('internal') ? 'true' : 'false' }} }">
                    @csrf
                    <div class="flex flex-wrap gap-4 text-sm">
                        <label class="flex items-center gap-2"><input type="radio" name="internal" value="0" x-on:change="internal = false" @checked(! old('internal'))> Reply to customer</label>
                        <label class="flex items-center gap-2"><input type="radio" name="internal" value="1" x-on:change="internal = true" @checked(old('internal'))> Internal note</label>
                    </div>
                    <p class="text-xs" :class="internal ? 'text-amber-700' : 'text-slate-500'"
                       x-text="internal ? 'Only JCT staff see internal notes.' : @js($syncs ? 'Sent to the customer\'s H-Mate when you save.' : 'This ticket is not linked to H-Mate; the reply is kept here only.')"></p>
                    <label class="sr-only" for="reply-body">Message</label>
                    <textarea id="reply-body" name="body" rows="5" class="textarea-modern" required>{{ old('body') }}</textarea>
                    <div class="flex flex-col md:flex-row md:items-end gap-3">
                        <div class="flex-1">
                            <label class="form-label" for="files">Attach files <span class="font-normal text-slate-400">(optional)</span></label>
                            <input id="files" type="file" name="files[]" multiple class="text-sm">
                        </div>
                        <div>
                            <label class="form-label" for="status_after">Then set status</label>
                            <select id="status_after" name="status_after" class="input">
                                <option value="">Leave as is</option>
                                @foreach(config('tickets.statuses') as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button class="btn-primary" x-text="internal ? 'Save note' : 'Send reply'">Send reply</button>
                    </div>
                </form>
            @endif
        </div>

        <aside class="space-y-4">
            <section class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 space-y-3">
                <div class="flex flex-wrap gap-1">@include('tickets.partials.badges', ['ticket' => $ticket])</div>
                <dl class="text-sm grid grid-cols-3 gap-y-2">
                    <dt class="text-slate-500">First reply</dt>
                    <dd class="col-span-2">
                        @if($ticket->first_response_at)
                            {{ $ticket->first_response_at->format('Y-m-d H:i') }}{{ $ticket->respondedLate() ? ' (late)' : '' }}
                        @else
                            due {{ $ticket->firstResponseDue()?->format('Y-m-d H:i') ?? '—' }}
                        @endif
                    </dd>
                    <dt class="text-slate-500">Resolve by</dt>
                    <dd class="col-span-2">{{ $ticket->resolved_at ? 'resolved ' . $ticket->resolved_at->format('Y-m-d H:i') : ($ticket->resolutionDue()?->format('Y-m-d H:i') ?? '—') }}</dd>
                    <dt class="text-slate-500">Reporter</dt>
                    <dd class="col-span-2 break-words">{{ $ticket->reporter_name ?? '—' }}{{ $ticket->reporter_email ? ' · ' . $ticket->reporter_email : '' }}</dd>
                    <dt class="text-slate-500">Subscription</dt>
                    <dd class="col-span-2">{{ $ticket->subscription ? $ticket->subscription->product?->name . ($ticket->subscription->plan ? ' · ' . $ticket->subscription->plan->name : '') . ' · ' . \App\Models\ClientProductSubscription::statusLabel($ticket->subscription->calculated_status) : '—' }}</dd>
                    <dt class="text-slate-500">H-Mate</dt>
                    <dd class="col-span-2 break-words">{{ $ticket->installation ? $ticket->installation->name . ' · ticket ' . $ticket->external_id : 'not linked' }}</dd>
                </dl>
            </section>

            @if($canEdit)
                <form method="POST" action="{{ route('tickets.update', $ticket) }}" class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 space-y-3">
                    @csrf @method('PATCH')
                    <div>
                        <label class="form-label" for="t-status">Status</label>
                        <select id="t-status" name="status" class="input">
                            @foreach(config('tickets.statuses') as $value => $label)
                                <option value="{{ $value }}" @selected($ticket->status === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="t-priority">Priority</label>
                        <select id="t-priority" name="priority" class="input">
                            @foreach(config('tickets.priorities') as $value => $p)
                                <option value="{{ $value }}" @selected($ticket->priority === $value)>{{ $p['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="t-assignee">Assigned to</label>
                        <select id="t-assignee" name="assigned_user_id" class="input">
                            <option value="">Nobody</option>
                            @foreach($staff as $user)
                                <option value="{{ $user->id }}" @selected($ticket->assigned_user_id === $user->id)>{{ $user->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="t-department">Department</label>
                        <select id="t-department" name="department" class="input">
                            <option value="">None</option>
                            @foreach(config('tickets.departments') as $department)
                                <option value="{{ $department }}" @selected($ticket->department === $department)>{{ $department }}</option>
                            @endforeach
                        </select>
                    </div>
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="hidden" name="escalated" value="0">
                        <input type="checkbox" name="escalated" value="1" @checked($ticket->escalated_at)> Escalated
                    </label>
                    <button class="btn-primary w-full">Save</button>
                </form>
            @endif

            @if($ticket->deliveries->isNotEmpty())
                <section class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
                    <h2 class="text-sm font-semibold text-slate-900 mb-2">Sent to H-Mate</h2>
                    <ul class="space-y-2 text-xs">
                        @foreach($ticket->deliveries as $delivery)
                            <li class="flex items-center justify-between gap-2">
                                <span>{{ $delivery->event }} · {{ $delivery->created_at->format('m-d H:i') }}</span>
                                <span class="{{ $delivery->status === 'delivered' ? 'text-emerald-700' : ($delivery->status === 'failed' ? 'text-rose-700 font-semibold' : 'text-amber-700') }}">
                                    {{ ucfirst($delivery->status) }}{{ $delivery->status !== 'delivered' && $delivery->attempts ? " ({$delivery->attempts} " . Str::plural('try', $delivery->attempts) . ')' : '' }}
                                </span>
                            </li>
                            @if($canEdit && $delivery->status !== 'delivered')
                                <li class="text-right">
                                    <form method="POST" action="{{ route('tickets.deliveries.retry', [$ticket, $delivery]) }}">@csrf <button class="text-indigo-700 hover:underline">Retry now</button></form>
                                </li>
                            @endif
                        @endforeach
                    </ul>
                </section>
            @endif

            <section class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
                <h2 class="text-sm font-semibold text-slate-900 mb-2">History</h2>
                <ul class="space-y-2 text-xs text-slate-600">
                    @forelse($history as $entry)
                        <li><span class="text-slate-400">{{ $entry->created_at->format('m-d H:i') }}</span> {{ $entry->description }}{{ $entry->causer ? ' · ' . $entry->causer->name : '' }}</li>
                    @empty
                        <li>No changes yet.</li>
                    @endforelse
                </ul>
            </section>
        </aside>
    </div>
</x-page>
