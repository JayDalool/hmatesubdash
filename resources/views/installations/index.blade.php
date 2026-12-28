<x-page eyebrow="Support" title="H-Mate installations" subtitle="Each customer's H-Mate. Tickets are accepted only from installations listed here, with their own API key.">
    <x-slot name="actions">
        <a href="{{ route('installations.create') }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">+ Add installation</a>
    </x-slot>

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-5 py-3 text-left font-semibold">Installation</th>
                        <th class="px-5 py-3 text-left font-semibold">Client</th>
                        <th class="px-5 py-3 text-left font-semibold">Webhook</th>
                        <th class="px-5 py-3 text-left font-semibold">Last call</th>
                        <th class="px-5 py-3 text-left font-semibold">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($installations as $installation)
                        <tr class="border-t border-slate-100 hover:bg-slate-50">
                            <td class="px-5 py-3">
                                <a href="{{ route('installations.show', $installation) }}" class="font-medium text-indigo-700 hover:underline">{{ $installation->name }}</a>
                                <div class="text-xs text-slate-500">{{ $installation->instance_id }}{{ $installation->product ? ' · ' . $installation->product->name : '' }}</div>
                            </td>
                            <td class="px-5 py-3 text-slate-700">{{ $installation->client?->name }}{{ $installation->branch ? ' · ' . $installation->branch->name : '' }}</td>
                            <td class="px-5 py-3 text-slate-600">
                                {{ $installation->webhook_url ? parse_url($installation->webhook_url, PHP_URL_HOST) : 'not set' }}
                                @if($installation->failed_deliveries_count)
                                    <span class="ml-1 inline-flex px-2 py-0.5 rounded-full text-xs font-semibold bg-rose-100 text-rose-700">{{ $installation->failed_deliveries_count }} failed</span>
                                @endif
                            </td>
                            <td class="px-5 py-3 text-slate-600">{{ $installation->last_seen_at?->diffForHumans() ?? 'never' }}</td>
                            <td class="px-5 py-3 text-slate-600">{{ ucfirst($installation->status) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-5 py-8 text-center text-slate-500">No installations yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-page>
