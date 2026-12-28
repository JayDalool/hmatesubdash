<x-page eyebrow="Customer timeline" :title="$client->name" subtitle="Subscriptions, contracts, payments, notes, tickets, backups and live access, newest first.">
    <x-slot name="actions">
        <a href="{{ route('clients.show', $client) }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">Client</a>
    </x-slot>

    <section class="flex flex-wrap gap-2 text-sm">
        <a href="{{ route('clients.timeline', $client) }}" class="px-3 py-1.5 rounded-xl border {{ ! $type ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50' }}">All</a>
        @foreach(\App\Support\ClientTimeline::LABELS as $key => $label)
            <a href="{{ route('clients.timeline', [$client, 'type' => $key]) }}" class="px-3 py-1.5 rounded-xl border {{ $type === $key ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50' }}">{{ $label }}</a>
        @endforeach
    </section>

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
        @if($events->isEmpty())
            <p class="text-sm text-slate-500">Nothing recorded yet.</p>
        @else
            <ol class="space-y-4">
                @foreach($events as $event)
                    <li class="flex gap-4 text-sm">
                        <div class="w-32 shrink-0 text-slate-500">{{ $event['at']->format('Y-m-d') }}<div class="text-xs">{{ $event['at']->format('H:i') }}</div></div>
                        <div class="border-l-2 border-slate-200 pl-4 min-w-0">
                            <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ \App\Support\ClientTimeline::LABELS[$event['kind']] }}</div>
                            <div class="text-slate-900">
                                @if($event['url'])<a href="{{ $event['url'] }}" class="hover:underline">{{ $event['title'] }}</a>@else{{ $event['title'] }}@endif
                            </div>
                            @if($event['detail'])<div class="text-slate-600 break-words">{{ $event['detail'] }}</div>@endif
                            @if($event['by'])<div class="text-xs text-slate-500">{{ $event['by'] }}</div>@endif
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
    </section>
</x-page>
