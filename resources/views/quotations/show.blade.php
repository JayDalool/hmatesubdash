<x-page eyebrow="Quotation" :title="$quotation->number . ' · ' . $quotation->client->name" :subtitle="'Status: ' . $quotation->statusLabel() . ($quotation->valid_until ? ' · valid until ' . $quotation->valid_until->format('Y-m-d') : '')">
    <x-slot name="actions">
        <a href="{{ route('clients.show', $quotation->client) }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">Client</a>
        @can('commercial.edit')
            @if($quotation->isEditable())
                <a href="{{ route('quotations.edit', $quotation) }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">Edit</a>
            @endif
            @if($quotation->status === 'draft')
                <form method="POST" action="{{ route('quotations.sent', $quotation) }}">@csrf<button class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">Mark as sent</button></form>
            @endif
        @endcan
    </x-slot>

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-5 py-3 text-left font-semibold">Product / plan</th>
                        <th class="px-5 py-3 text-left font-semibold">Branch</th>
                        <th class="px-5 py-3 text-left font-semibold">Term</th>
                        <th class="px-5 py-3 text-right font-semibold">Qty</th>
                        <th class="px-5 py-3 text-right font-semibold">Price per term</th>
                        <th class="px-5 py-3 text-right font-semibold">Discount</th>
                        <th class="px-5 py-3 text-right font-semibold">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($quotation->items as $item)
                        <tr class="border-t border-slate-100 align-top">
                            <td class="px-5 py-3">
                                <div class="font-medium text-slate-900">{{ $item->product?->name }}{{ $item->plan ? ' · ' . $item->plan->name : '' }}</div>
                                @if($item->description)<div class="text-slate-500">{{ $item->description }}</div>@endif
                            </td>
                            <td class="px-5 py-3 text-slate-600">{{ $item->branch?->name ?? 'Whole client' }}</td>
                            <td class="px-5 py-3 text-slate-600">{{ $item->periods }} × {{ $item->term === 'annual' ? 'year' : 'month' }}</td>
                            <td class="px-5 py-3 text-right">{{ $item->quantity }}</td>
                            <td class="px-5 py-3 text-right">{{ \App\Support\Money::format($item->unit_price) }}</td>
                            <td class="px-5 py-3 text-right">{{ (float) $item->discount_percent }}%</td>
                            <td class="px-5 py-3 text-right font-medium">{{ \App\Support\Money::format($item->total()) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="text-sm">
                    <tr class="border-t border-slate-200"><td colspan="6" class="px-5 py-2 text-right text-slate-500">Subtotal</td><td class="px-5 py-2 text-right">{{ \App\Support\Money::format($quotation->subtotal()) }}</td></tr>
                    <tr><td colspan="6" class="px-5 py-2 text-right text-slate-500">Tax / fees ({{ (float) $quotation->tax_percent }}%)</td><td class="px-5 py-2 text-right">{{ \App\Support\Money::format($quotation->tax()) }}</td></tr>
                    <tr class="font-semibold"><td colspan="6" class="px-5 py-2 text-right">Total</td><td class="px-5 py-2 text-right whitespace-nowrap">{{ \App\Support\Money::format($quotation->total(), $quotation->currency) }}</td></tr>
                </tfoot>
            </table>
        </div>
    </section>

    @if($quotation->notes)
        <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
            <h2 class="text-lg font-semibold text-slate-900 mb-2">Notes</h2>
            <p class="text-sm text-slate-700 whitespace-pre-line">{{ $quotation->notes }}</p>
        </section>
    @endif

    @if($quotation->contract)
        <section class="rounded-2xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm text-emerald-800">
            Accepted {{ $quotation->decided_at?->format('Y-m-d') }}. Contract
            <a href="{{ route('contracts.show', $quotation->contract) }}" class="font-semibold underline">{{ $quotation->contract->number }}</a>.
        </section>
    @endif

    @can('commercial.edit')
        @if($quotation->isEditable())
            <section class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <form method="POST" action="{{ route('quotations.accept', $quotation) }}" class="form-card space-y-3" onsubmit="this.querySelector('button').disabled = true">
                    @csrf
                    <h2 class="text-lg font-semibold text-slate-900">Client accepted</h2>
                    <p class="text-sm text-slate-500">Creates contract with value {{ \App\Support\Money::format($quotation->total(), $quotation->currency) }} and one instalment for the full amount, which you can split afterwards.</p>
                    <label class="form-label" for="start_date">Contract start date</label>
                    <input id="start_date" type="date" name="start_date" value="{{ today()->toDateString() }}" class="input" required>
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="hidden" name="create_subscriptions" value="0">
                        <input type="checkbox" name="create_subscriptions" value="1" checked> Create a subscription for each line
                    </label>
                    <button class="btn-success">Accept and create contract</button>
                </form>
                <form method="POST" action="{{ route('quotations.reject', $quotation) }}" class="form-card space-y-3" onsubmit="this.querySelector('button').disabled = true">
                    @csrf
                    <h2 class="text-lg font-semibold text-slate-900">Client declined</h2>
                    <label class="form-label" for="reason">Reason (optional)</label>
                    <input id="reason" type="text" name="reason" class="input" maxlength="1000">
                    <button class="btn-danger">Mark as rejected</button>
                </form>
            </section>
        @endif
    @endcan

    @include('attachments.list', ['owner' => $quotation, 'type' => 'quotations', 'canEdit' => auth()->user()->can('commercial.edit')])

    @can('commercial.edit')
        @if($quotation->status !== 'accepted')
            <form method="POST" action="{{ route('quotations.destroy', $quotation) }}" onsubmit="return confirm('Delete quotation {{ $quotation->number }}?')" class="flex justify-end">
                @csrf @method('DELETE')
                <button class="text-sm text-rose-600 hover:underline">Delete quotation</button>
            </form>
        @endif
    @endcan
</x-page>
