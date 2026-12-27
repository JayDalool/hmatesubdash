@php $canEdit = auth()->user()->can('leads.edit'); @endphp
<x-page eyebrow="Lead" :title="$lead->company_name" :subtitle="collect([$lead->contact_name, $lead->email, $lead->phone, $lead->location])->filter()->implode(' · ')">
    <x-slot name="actions">
        @if($lead->client)<a href="{{ route('clients.show', $lead->client) }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">Client</a>@endif
        @if($canEdit)<a href="{{ route('leads.edit', $lead) }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">Edit</a>@endif
    </x-slot>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
        <div class="xl:col-span-2 space-y-4">
            @if($canEdit && ! $lead->client_id)
                <form method="POST" action="{{ route('leads.activities.store', $lead) }}" class="form-card grid grid-cols-1 md:grid-cols-4 gap-3">
                    @csrf
                    <h2 class="md:col-span-4 text-lg font-semibold text-slate-900">Record a follow-up</h2>
                    <div>
                        <label class="form-label" for="a-type">Type</label>
                        <select id="a-type" name="type" class="input">
                            @foreach(config('leads.activity_types') as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label class="form-label" for="a-body">What happened</label>
                        <input id="a-body" type="text" name="body" class="input" required maxlength="5000">
                    </div>
                    <div>
                        <label class="form-label" for="a-next">Next follow-up</label>
                        <input id="a-next" type="date" name="next_follow_up_on" value="{{ $lead->next_follow_up_on?->toDateString() }}" class="input">
                    </div>
                    <div class="md:col-span-4 flex justify-end"><button class="btn-primary">Save</button></div>
                </form>
            @endif

            <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
                <h2 class="text-lg font-semibold text-slate-900 mb-3">History</h2>
                <ol class="space-y-3 text-sm">
                    @foreach($lead->activities as $activity)
                        <li class="border-l-2 {{ $activity->type === 'stage' ? 'border-indigo-300' : 'border-slate-200' }} pl-3">
                            <div class="text-slate-500 text-xs">{{ $activity->created_at->format('Y-m-d H:i') }} · {{ config('leads.activity_types.' . $activity->type, $activity->type === 'stage' ? 'Update' : ucfirst($activity->type)) }} · {{ $activity->user?->name ?? 'System' }}</div>
                            <div class="text-slate-800 whitespace-pre-line">{{ $activity->body }}</div>
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>

        <aside class="space-y-4">
            <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5 text-sm space-y-2">
                <p><span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold {{ $lead->stageBadge() }}">{{ $lead->stageLabel() }}</span>
                    @if($lead->lost_reason)<span class="text-slate-500 ml-1">{{ $lead->lost_reason }}</span>@endif</p>
                <dl class="grid grid-cols-2 gap-y-1">
                    <dt class="text-slate-500">Interested in</dt><dd>{{ $lead->product?->name ?? '—' }}{{ $lead->plan ? ' · ' . $lead->plan->name : '' }}</dd>
                    <dt class="text-slate-500">Branches</dt><dd>{{ $lead->branches_count ?? '—' }}</dd>
                    <dt class="text-slate-500">Expected value</dt><dd>{{ $lead->expected_value !== null ? \App\Support\Money::format($lead->expected_value, \App\Support\Settings::currency()) : '—' }}</dd>
                    <dt class="text-slate-500">Source</dt><dd>{{ $lead->source ?? '—' }}</dd>
                    <dt class="text-slate-500">Owner</dt><dd>{{ $lead->owner?->name ?? '—' }}</dd>
                    <dt class="text-slate-500">Next follow-up</dt><dd class="{{ $lead->isFollowUpDue() ? 'text-rose-600 font-semibold' : '' }}">{{ $lead->next_follow_up_on?->format('Y-m-d') ?? '—' }}</dd>
                </dl>
                @if($lead->notes)<p class="text-slate-600 whitespace-pre-line pt-2 border-t border-slate-100">{{ $lead->notes }}</p>@endif
            </section>

            @if($canEdit && ! $lead->client_id)
                <form method="POST" action="{{ route('leads.stage', $lead) }}" class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5 space-y-3" x-data="{ stage: @js($lead->stage) }">
                    @csrf
                    <label class="form-label" for="stage">Stage</label>
                    <select id="stage" name="stage" class="input" x-model="stage">
                        @foreach(config('leads.stages') as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    <div x-show="stage === 'lost'" style="display:none">
                        <label class="form-label" for="lost_reason">Why lost</label>
                        <input id="lost_reason" type="text" name="lost_reason" class="input" maxlength="255">
                    </div>
                    <button class="btn-secondary w-full">Update stage</button>
                </form>
            @endif

            @if($canEdit && $lead->stage === 'won' && ! $lead->client_id && auth()->user()->can('clients.edit'))
                <form method="POST" action="{{ route('leads.convert', $lead) }}" class="bg-emerald-50 rounded-2xl border border-emerald-200 p-5 space-y-2 text-sm">
                    @csrf
                    <p class="text-emerald-800">Creates the client and its contact from this lead, then opens a quotation with the product filled in.</p>
                    <button class="btn-success w-full">Convert to client</button>
                </form>
            @endif
            @if($lead->client)
                <p class="text-sm text-slate-600">Converted to <a href="{{ route('clients.show', $lead->client) }}" class="text-indigo-700 hover:underline">{{ $lead->client->name }}</a> on {{ $lead->converted_at?->format('Y-m-d') }}.</p>
            @endif
        </aside>
    </div>
</x-page>
