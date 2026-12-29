{{-- Contracts and quotations of one client, with the client's documents (commercial.view). --}}
@php
    use App\Support\Money;
    $openContracts = $client->contracts->filter->isOpen();
    $balances = Money::byCurrency($openContracts, fn ($c) => $c->balance(), fn ($c) => $c->currency);
    $overdue = Money::byCurrency($openContracts, fn ($c) => $c->overdueAmount(), fn ($c) => $c->currency);
    $commercialCard = 'min-w-0 rounded-[10px] border border-black/[.08] bg-white px-4 py-4 sm:px-[18px]';
    $commercialTable = 'w-full border-collapse text-[13px] [&_td]:whitespace-nowrap [&_td]:border-b [&_td]:border-black/[.08] [&_td]:px-2 [&_td]:py-1.5 [&_th]:whitespace-nowrap [&_th]:border-b [&_th]:border-black/[.08] [&_th]:px-2 [&_th]:py-1.5 [&_th]:text-left [&_th]:font-medium [&_th]:text-gray-600 [&_tbody:last-child>tr:last-child>td]:border-b-0';
    $commercialLink = 'rounded-sm font-medium text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600';
@endphp

<section class="{{ $commercialCard }}" aria-labelledby="commercial-heading">
    <div class="flex flex-wrap items-center gap-2">
        <h2 id="commercial-heading" class="text-sm font-semibold">Contracts and quotations</h2>
        @can('commercial.edit')
            <span class="ml-auto flex gap-2">
                <a href="{{ route('quotations.create', ['client_id' => $client->id]) }}" class="btn-secondary btn-sm">+ Quotation</a>
                <a href="{{ route('contracts.create', ['client_id' => $client->id]) }}" class="btn-secondary btn-sm">+ Contract</a>
            </span>
        @endcan
    </div>
    <p class="mb-2 mt-0.5 text-[13px] text-gray-600">Balance {{ Money::formatTotals($balances) }} · overdue <span class="{{ array_sum($overdue) > 0 ? 'font-semibold text-[#a32222]' : '' }}">{{ Money::formatTotals($overdue) }}</span></p>

    <div class="relative -mx-4 overflow-x-auto px-4 sm:-mx-[18px] sm:px-[18px]">
        <table class="{{ $commercialTable }}">
            <thead>
                <tr><th>Contract</th><th>Period</th><th class="!text-right">Value</th><th class="!text-right">Balance</th><th class="!text-right">Overdue</th><th>Status</th></tr>
            </thead>
            <tbody>
                @forelse($client->contracts as $contract)
                    @php $contractOverdue = $contract->overdueAmount(); @endphp
                    <tr>
                        <td><a href="{{ route('contracts.show', $contract) }}" class="{{ $commercialLink }}">{{ $contract->number }}</a></td>
                        <td class="text-gray-600">{{ $contract->start_date->format('j M Y') }} → {{ $contract->end_date?->format('j M Y') ?? 'open' }}</td>
                        <td class="text-right tabular-nums">{{ Money::format($contract->value, $contract->currency) }}</td>
                        <td class="text-right tabular-nums">{{ Money::format($contract->balance(), $contract->currency) }}</td>
                        <td class="text-right tabular-nums {{ $contractOverdue > 0 ? 'font-semibold text-[#a32222]' : 'text-gray-500' }}">{{ Money::format($contractOverdue, $contract->currency) }}</td>
                        <td><span class="inline-flex rounded-full px-2 py-px text-xs font-medium {{ $contract->statusBadge() }}">{{ $contract->statusLabel() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-gray-600">No contracts yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="relative -mx-4 mt-4 overflow-x-auto px-4 sm:-mx-[18px] sm:px-[18px]">
        <table class="{{ $commercialTable }}">
            <thead>
                <tr><th>Quotation</th><th>Issued</th><th class="!text-right">Total</th><th>Status</th></tr>
            </thead>
            <tbody>
                @forelse($client->quotations as $quotation)
                    <tr>
                        <td><a href="{{ route('quotations.show', $quotation) }}" class="{{ $commercialLink }}">{{ $quotation->number }}</a></td>
                        <td class="text-gray-600">{{ $quotation->issue_date->format('j M Y') }}</td>
                        <td class="text-right tabular-nums">{{ Money::format($quotation->total(), $quotation->currency) }}</td>
                        <td class="text-gray-600">{{ $quotation->statusLabel() }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-gray-600">No quotations yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

@include('attachments.list', ['owner' => $client, 'type' => 'clients', 'canEdit' => auth()->user()->can('commercial.edit'), 'compact' => true])
