<x-page eyebrow="Commercial" title="Quotations" subtitle="Proposals sent to clients. Accepting one creates the contract and its subscriptions.">
    @can('commercial.edit')
        <x-slot name="actions">
            <a href="{{ route('quotations.create') }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">+ New Quotation</a>
        </x-slot>
    @endcan

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-4">
        <form method="GET" action="{{ route('quotations.index') }}" class="flex flex-col sm:flex-row gap-2">
            <input type="text" name="q" value="{{ $search }}" placeholder="Search by number or client…" class="input sm:w-80">
            <select name="status" class="input sm:w-48">
                <option value="">All statuses</option>
                @foreach(\App\Models\Quotation::STATUSES as $value => $label)
                    <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="btn-primary">Filter</button>
        </form>
    </section>

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-5 py-3 text-left font-semibold">Number</th>
                        <th class="px-5 py-3 text-left font-semibold">Client</th>
                        <th class="px-5 py-3 text-left font-semibold">Issued</th>
                        <th class="px-5 py-3 text-left font-semibold">Valid until</th>
                        <th class="px-5 py-3 text-right font-semibold">Total</th>
                        <th class="px-5 py-3 text-left font-semibold">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($quotations as $quotation)
                        <tr class="border-t border-slate-100 hover:bg-slate-50">
                            <td class="px-5 py-3 font-medium"><a href="{{ route('quotations.show', $quotation) }}" class="text-indigo-700 hover:underline">{{ $quotation->number }}</a></td>
                            <td class="px-5 py-3 text-slate-900">{{ $quotation->client?->name }}</td>
                            <td class="px-5 py-3 text-slate-600">{{ $quotation->issue_date->format('Y-m-d') }}</td>
                            <td class="px-5 py-3 text-slate-600">{{ $quotation->valid_until?->format('Y-m-d') ?? '—' }}</td>
                            <td class="px-5 py-3 text-right text-slate-900 whitespace-nowrap">{{ \App\Support\Money::format($quotation->total(), $quotation->currency) }}</td>
                            <td class="px-5 py-3"><span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-700">{{ $quotation->statusLabel() }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-8 text-center text-slate-500">No quotations yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3">{{ $quotations->links() }}</div>
    </section>
</x-page>
