@php
    use App\Support\Money;
    $openContracts = $client->contracts->filter->isOpen();
    $balances = Money::byCurrency($openContracts, fn ($c) => $c->balance(), fn ($c) => $c->currency);
    $overdue = Money::byCurrency($openContracts, fn ($c) => $c->overdueAmount(), fn ($c) => $c->currency);
@endphp

<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
        <h4 class="text-xl font-semibold text-slate-900">Quotations and contracts</h4>
        <p class="text-sm text-slate-500">Balance {{ Money::formatTotals($balances) }} · overdue <span class="{{ array_sum($overdue) > 0 ? 'text-rose-600 font-semibold' : '' }}">{{ Money::formatTotals($overdue) }}</span></p>
    </div>
    @can('commercial.edit')
        <div class="flex gap-2">
            <a href="{{ route('quotations.create', ['client_id' => $client->id]) }}" class="btn-secondary">+ Quotation</a>
            <a href="{{ route('contracts.create', ['client_id' => $client->id]) }}" class="btn-primary">+ Contract</a>
        </div>
    @endcan
</div>

<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <table class="min-w-full text-sm">
        <thead class="bg-slate-50 text-slate-600">
            <tr>
                <th class="px-4 py-2 text-left font-semibold">Contract</th>
                <th class="px-4 py-2 text-left font-semibold">Period</th>
                <th class="px-4 py-2 text-right font-semibold">Value</th>
                <th class="px-4 py-2 text-right font-semibold">Balance</th>
                <th class="px-4 py-2 text-right font-semibold">Overdue</th>
                <th class="px-4 py-2 text-left font-semibold">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($client->contracts as $contract)
                @php $contractOverdue = $contract->overdueAmount(); @endphp
                <tr class="border-t border-slate-100">
                    <td class="px-4 py-2"><a href="{{ route('contracts.show', $contract) }}" class="text-indigo-700 hover:underline font-medium">{{ $contract->number }}</a></td>
                    <td class="px-4 py-2 text-slate-600 whitespace-nowrap">{{ $contract->start_date->format('Y-m-d') }} → {{ $contract->end_date?->format('Y-m-d') ?? 'open' }}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">{{ Money::format($contract->value, $contract->currency) }}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">{{ Money::format($contract->balance()) }}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap {{ $contractOverdue > 0 ? 'text-rose-600 font-semibold' : 'text-slate-400' }}">{{ Money::format($contractOverdue) }}</td>
                    <td class="px-4 py-2"><span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold {{ $contract->statusBadge() }}">{{ $contract->statusLabel() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-6 text-center text-slate-500">No contracts yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <table class="min-w-full text-sm">
        <thead class="bg-slate-50 text-slate-600">
            <tr>
                <th class="px-4 py-2 text-left font-semibold">Quotation</th>
                <th class="px-4 py-2 text-left font-semibold">Issued</th>
                <th class="px-4 py-2 text-right font-semibold">Total</th>
                <th class="px-4 py-2 text-left font-semibold">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($client->quotations as $quotation)
                <tr class="border-t border-slate-100">
                    <td class="px-4 py-2"><a href="{{ route('quotations.show', $quotation) }}" class="text-indigo-700 hover:underline font-medium">{{ $quotation->number }}</a></td>
                    <td class="px-4 py-2 text-slate-600">{{ $quotation->issue_date->format('Y-m-d') }}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">{{ Money::format($quotation->total(), $quotation->currency) }}</td>
                    <td class="px-4 py-2 text-slate-600">{{ $quotation->statusLabel() }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="px-4 py-6 text-center text-slate-500">No quotations yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

@include('attachments.list', ['owner' => $client, 'type' => 'clients', 'canEdit' => auth()->user()->can('commercial.edit')])
