<x-page eyebrow="H-Mate installation" :title="$installation->name" :subtitle="$installation->client->name . ($installation->branch ? ' · ' . $installation->branch->name : '') . ' · ' . $installation->instance_id">
    <x-slot name="actions">
        <a href="{{ route('installations.edit', $installation) }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">Edit</a>
        <a href="{{ route('tickets.index', ['view' => 'all', 'client_id' => $installation->client_id]) }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">Tickets</a>
    </x-slot>

    @if($issued = session('issued'))
        <section class="rounded-2xl border border-amber-300 bg-amber-50 p-5 space-y-3">
            <h2 class="font-semibold text-amber-900">Copy these now. They will not be shown again.</h2>
            @isset($issued['api_key'])
                <div>
                    <p class="text-xs text-amber-800 mb-1">API key: goes into H-Mate's HUB settings. H-Mate sends it as <code>Authorization: Bearer …</code></p>
                    <code class="block break-all rounded-lg bg-white border border-amber-200 px-3 py-2 text-sm select-all">{{ $issued['api_key'] }}</code>
                </div>
            @endisset
            @isset($issued['webhook_secret'])
                <div>
                    <p class="text-xs text-amber-800 mb-1">Webhook secret: H-Mate uses it to check the <code>X-Hub-Signature</code> on replies from HUB</p>
                    <code class="block break-all rounded-lg bg-white border border-amber-200 px-3 py-2 text-sm select-all">{{ $issued['webhook_secret'] }}</code>
                </div>
            @endisset
        </section>
    @endif

    <section class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 space-y-2 text-sm">
            <h2 class="font-semibold text-slate-900">API key</h2>
            <p class="text-slate-600">{{ $installation->api_key_last4 ? 'Ends in …' . $installation->api_key_last4 : 'None issued' }} · last call {{ $installation->last_seen_at?->diffForHumans() ?? 'never' }}</p>
            <form method="POST" action="{{ route('installations.api-key', $installation) }}" onsubmit="return confirm('Replace the API key? The current key stops working at once.')">
                @csrf <button class="btn-secondary">Replace API key</button>
            </form>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 space-y-2 text-sm">
            <h2 class="font-semibold text-slate-900">Webhook</h2>
            <p class="text-slate-600 break-all">{{ $installation->webhook_url ?? 'No URL set: replies stay in HUB.' }}</p>
            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('installations.ping', $installation) }}">@csrf <button class="btn-secondary" @disabled(! $installation->sendsWebhooks())>Send test</button></form>
                <form method="POST" action="{{ route('installations.webhook-secret', $installation) }}" onsubmit="return confirm('Replace the webhook secret? H-Mate must be given the new one.')">
                    @csrf <button class="btn-secondary">Replace secret</button>
                </form>
            </div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 space-y-1 text-sm">
            <h2 class="font-semibold text-slate-900">Details</h2>
            <p class="text-slate-600">Product: {{ $installation->product?->name ?? '—' }}</p>
            <p class="text-slate-600">Status: {{ ucfirst($installation->status) }}</p>
            @if($installation->notes)<p class="text-slate-600 whitespace-pre-line">{{ $installation->notes }}</p>@endif
        </div>
    </section>

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200">
            <h2 class="text-lg font-semibold text-slate-900">Deliveries to H-Mate</h2>
            <p class="text-sm text-slate-500">Failed deliveries are retried automatically for about 16 hours, then marked failed.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-5 py-3 text-left font-semibold">When</th>
                        <th class="px-5 py-3 text-left font-semibold">Event</th>
                        <th class="px-5 py-3 text-left font-semibold">Ticket</th>
                        <th class="px-5 py-3 text-left font-semibold">Result</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($deliveries as $delivery)
                        <tr class="border-t border-slate-100 align-top">
                            <td class="px-5 py-3 text-slate-600 whitespace-nowrap">{{ $delivery->created_at->format('Y-m-d H:i') }}</td>
                            <td class="px-5 py-3">{{ $delivery->event }}</td>
                            <td class="px-5 py-3">@if($delivery->ticket)<a href="{{ route('tickets.show', $delivery->ticket) }}" class="text-indigo-700 hover:underline">{{ $delivery->ticket->number }}</a>@else — @endif</td>
                            <td class="px-5 py-3">
                                <span class="{{ $delivery->status === 'delivered' ? 'text-emerald-700' : ($delivery->status === 'failed' ? 'text-rose-700 font-semibold' : 'text-amber-700') }}">{{ ucfirst($delivery->status) }}</span>
                                <span class="text-slate-500">· {{ $delivery->attempts }} {{ Str::plural('try', $delivery->attempts) }}{{ $delivery->last_response_code ? ' · HTTP ' . $delivery->last_response_code : '' }}</span>
                                @if($delivery->status !== 'delivered' && $delivery->last_error)
                                    <div class="text-xs text-slate-500 break-all">{{ Str::limit($delivery->last_error, 200) }}</div>
                                @endif
                                @if($delivery->status === 'pending' && $delivery->next_attempt_at)
                                    <div class="text-xs text-slate-500">next try {{ $delivery->next_attempt_at->diffForHumans() }}</div>
                                @endif
                            </td>
                            <td class="px-5 py-3 text-right">
                                @if($delivery->status !== 'delivered')
                                    <form method="POST" action="{{ route('webhook-deliveries.retry', $delivery) }}">@csrf <button class="text-indigo-700 hover:underline">Retry now</button></form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-5 py-8 text-center text-slate-500">Nothing sent yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-page>
