@php use App\Support\Money; @endphp
<x-page eyebrow="Commercial" title="Contracts and balances" subtitle="Paid, balance and overdue amounts come from the payment schedule and the payments recorded against each contract.">
    @can('commercial.edit')
        <x-slot name="actions">
            <a href="{{ route('contracts.create') }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">+ New Contract</a>
        </x-slot>
    @endcan

    <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        @foreach(['value' => 'Open contract value', 'paid' => 'Paid', 'balance' => 'Balance', 'overdue' => 'Overdue'] as $key => $label)
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
                <p class="text-sm text-slate-500">{{ $label }}</p>
                <p class="mt-2 text-xl font-bold {{ $key === 'overdue' && array_sum($totals['overdue']) > 0 ? 'text-rose-600' : 'text-slate-900' }}">{{ Money::formatTotals($totals[$key]) }}</p>
            </div>
        @endforeach
    </section>
    <p class="text-xs text-slate-500 -mt-3">Totals cover draft and active contracts in this list, per currency.</p>

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-4">
        <form method="GET" action="{{ route('contracts.index') }}" class="flex flex-col sm:flex-row gap-2 sm:items-center">
            <input type="text" name="q" value="{{ $search }}" placeholder="Search by number or client…" class="input sm:w-80">
            <select name="status" class="input sm:w-48">
                <option value="">All statuses</option>
                @foreach(\App\Models\Contract::STATUSES as $value => $label)
                    <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="overdue" value="1" @checked($onlyOverdue)> Overdue only</label>
            <button class="btn-primary">Filter</button>
        </form>
    </section>

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-5 py-3 text-left font-semibold">Contract</th>
                        <th class="px-5 py-3 text-left font-semibold">Client</th>
                        <th class="px-5 py-3 text-left font-semibold">Period</th>
                        <th class="px-5 py-3 text-right font-semibold">Value</th>
                        <th class="px-5 py-3 text-right font-semibold">Paid</th>
                        <th class="px-5 py-3 text-right font-semibold">Balance</th>
                        <th class="px-5 py-3 text-right font-semibold">Overdue</th>
                        <th class="px-5 py-3 text-left font-semibold">Next due</th>
                        <th class="px-5 py-3 text-left font-semibold">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($contracts as $contract)
                        @php $next = $contract->nextDue(); $overdue = $contract->overdueAmount(); @endphp
                        <tr class="border-t border-slate-100 hover:bg-slate-50">
                            <td class="px-5 py-3 font-medium"><a href="{{ route('contracts.show', $contract) }}" class="text-indigo-700 hover:underline">{{ $contract->number }}</a></td>
                            <td class="px-5 py-3 text-slate-900">{{ $contract->client?->name }}</td>
                            <td class="px-5 py-3 text-slate-600 whitespace-nowrap">{{ $contract->start_date->format('Y-m-d') }} → {{ $contract->end_date?->format('Y-m-d') ?? 'open' }}</td>
                            <td class="px-5 py-3 text-right whitespace-nowrap">{{ Money::format($contract->value, $contract->currency) }}</td>
                            <td class="px-5 py-3 text-right whitespace-nowrap">{{ Money::format($contract->paidTotal()) }}</td>
                            <td class="px-5 py-3 text-right whitespace-nowrap font-medium">{{ Money::format($contract->balance()) }}</td>
                            <td class="px-5 py-3 text-right whitespace-nowrap {{ $overdue > 0 ? 'text-rose-600 font-semibold' : 'text-slate-400' }}">{{ Money::format($overdue) }}</td>
                            <td class="px-5 py-3 text-slate-600 whitespace-nowrap">{{ $next ? $next->due_date->format('Y-m-d') . ' · ' . Money::format($next->outstanding()) : '—' }}</td>
                            <td class="px-5 py-3"><span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold {{ $contract->statusBadge() }}">{{ $contract->statusLabel() }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="px-5 py-8 text-center text-slate-500">No contracts found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-page>
