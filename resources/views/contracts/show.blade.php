@php
    use App\Support\Money;
    $canEdit = auth()->user()->can('commercial.edit');
    $canPay = auth()->user()->can('payments.edit');
    $scheduleGap = round((float) $contract->value - $contract->scheduledTotal(), 2);
    $overdue = $contract->overdueAmount();
    $next = $contract->nextDue();
@endphp
<x-page eyebrow="Contract" :title="$contract->number . ' · ' . $contract->client->name"
        :subtitle="$contract->start_date->format('Y-m-d') . ' → ' . ($contract->end_date?->format('Y-m-d') ?? 'open') . ($contract->quotation ? ' · from quotation ' . $contract->quotation->number : '')">
    <x-slot name="actions">
        <a href="{{ route('clients.show', $contract->client) }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">Client</a>
        @if($contract->quotation)
            <a href="{{ route('quotations.show', $contract->quotation) }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">Quotation</a>
        @endif
        @if($canEdit)
            <a href="{{ route('contracts.edit', $contract) }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">Edit</a>
        @endif
    </x-slot>

    <section class="grid grid-cols-2 xl:grid-cols-5 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <p class="text-sm text-slate-500">Status</p>
            <p class="mt-2"><span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold {{ $contract->statusBadge() }}">{{ $contract->statusLabel() }}</span></p>
            @if($contract->status_reason)<p class="mt-2 text-xs text-slate-500">{{ $contract->status_reason }}</p>@endif
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5"><p class="text-sm text-slate-500">Value</p><p class="mt-2 text-xl font-bold text-slate-900">{{ Money::format($contract->value, $contract->currency) }}</p></div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5"><p class="text-sm text-slate-500">Paid</p><p class="mt-2 text-xl font-bold text-slate-900">{{ Money::format($contract->paidTotal(), $contract->currency) }}</p></div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5"><p class="text-sm text-slate-500">Balance</p><p class="mt-2 text-xl font-bold text-slate-900">{{ Money::format($contract->balance(), $contract->currency) }}</p></div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <p class="text-sm text-slate-500">Overdue</p>
            <p class="mt-2 text-xl font-bold {{ $overdue > 0 ? 'text-rose-600' : 'text-slate-900' }}">{{ Money::format($overdue, $contract->currency) }}</p>
            <p class="mt-1 text-xs text-slate-500">Next due: {{ $next ? $next->due_date->format('Y-m-d') . ' · ' . Money::format($next->outstanding()) : 'nothing' }}</p>
        </div>
    </section>

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <h2 class="text-lg font-semibold text-slate-900">Payment schedule</h2>
                <p class="text-sm text-slate-500">Payments fill the instalments oldest first; a partial payment leaves the rest outstanding.</p>
            </div>
        </div>
        @if(abs($scheduleGap) >= 0.01)
            <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-800">
                The schedule adds up to {{ Money::format($contract->scheduledTotal(), $contract->currency) }}, which is {{ Money::format(abs($scheduleGap)) }} {{ $scheduleGap > 0 ? 'less' : 'more' }} than the contract value.
            </div>
        @endif
        <div class="relative overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-4 py-2 text-left font-semibold">Due</th>
                        <th class="px-4 py-2 text-left font-semibold">Description</th>
                        <th class="px-4 py-2 text-left font-semibold">Invoice ref.</th>
                        <th class="px-4 py-2 text-right font-semibold">Amount</th>
                        <th class="px-4 py-2 text-right font-semibold">Paid</th>
                        <th class="px-4 py-2 text-right font-semibold">Outstanding</th>
                        <th class="px-4 py-2 text-left font-semibold">Status</th>
                        @if($canEdit)<th class="px-4 py-2"></th>@endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($schedule as $instalment)
                        @php
                            $state = $instalment->status();
                            $badge = ['paid' => 'bg-emerald-100 text-emerald-700', 'overdue' => 'bg-rose-100 text-rose-700', 'partial' => 'bg-amber-100 text-amber-700', 'due' => 'bg-slate-100 text-slate-700'][$state];
                        @endphp
                        <tr class="border-t border-slate-100" x-data="{ editing: false }">
                            <td class="px-4 py-2 whitespace-nowrap">{{ $instalment->due_date->format('Y-m-d') }}</td>
                            <td class="px-4 py-2 text-slate-600">{{ $instalment->description ?? '—' }}</td>
                            <td class="px-4 py-2 text-slate-600">{{ $instalment->invoice_reference ?? '—' }}</td>
                            <td class="px-4 py-2 text-right">{{ Money::format($instalment->amount) }}</td>
                            <td class="px-4 py-2 text-right">{{ Money::format($instalment->paid) }}</td>
                            <td class="px-4 py-2 text-right font-medium">{{ Money::format($instalment->outstanding()) }}</td>
                            <td class="px-4 py-2"><span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold {{ $badge }}">{{ ucfirst($state) }}</span></td>
                            @if($canEdit)
                                <td class="px-4 py-2 text-right whitespace-nowrap">
                                    <button type="button" class="text-indigo-700 hover:underline" x-on:click="editing = ! editing">Edit</button>
                                    <form method="POST" action="{{ route('instalments.destroy', $instalment) }}" class="inline" onsubmit="return confirm('Remove this instalment?')">
                                        @csrf @method('DELETE')
                                        <button class="ml-2 text-rose-600 hover:underline">Remove</button>
                                    </form>
                                    <div x-show="editing" style="display: none" class="mt-2">
                                        <form method="POST" action="{{ route('instalments.update', $instalment) }}" class="grid grid-cols-2 gap-2 text-left">
                                            @csrf @method('PUT')
                                            <input type="date" name="due_date" value="{{ $instalment->due_date->format('Y-m-d') }}" class="input" required aria-label="Due date">
                                            <input type="number" step="0.01" min="0.01" name="amount" value="{{ $instalment->amount }}" class="input" required aria-label="Amount">
                                            <input type="text" name="description" value="{{ $instalment->description }}" class="input" placeholder="Description" aria-label="Description">
                                            <input type="text" name="invoice_reference" value="{{ $instalment->invoice_reference }}" class="input" placeholder="Invoice ref." aria-label="Invoice reference">
                                            <button class="btn-primary col-span-2">Save</button>
                                        </form>
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-4 py-6 text-center text-slate-500">No instalments. Add one or split the value below.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($canEdit)
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
                <form method="POST" action="{{ route('contracts.instalments.split', $contract) }}" class="bg-slate-50 border border-slate-200 rounded-2xl p-4 grid grid-cols-2 md:grid-cols-4 gap-3 items-end"
                      onsubmit="return confirm('Replace the whole schedule with equal instalments?')">
                    @csrf
                    <div><label class="form-label" for="split-count">Instalments</label><input id="split-count" type="number" name="count" min="1" max="120" value="{{ max(1, $schedule->count()) }}" class="input" required></div>
                    <div><label class="form-label" for="split-first">First due</label><input id="split-first" type="date" name="first_due_date" value="{{ $contract->start_date->format('Y-m-d') }}" class="input" required></div>
                    <div><label class="form-label" for="split-every">Every</label>
                        <select id="split-every" name="every" class="input"><option value="1">Month</option><option value="3">3 months</option><option value="6">6 months</option><option value="12">Year</option></select>
                    </div>
                    <button class="btn-secondary">Split value</button>
                </form>
                <form method="POST" action="{{ route('contracts.instalments.store', $contract) }}" class="bg-slate-50 border border-slate-200 rounded-2xl p-4 grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
                    @csrf
                    <div><label class="form-label" for="new-due">Due</label><input id="new-due" type="date" name="due_date" class="input" required></div>
                    <div><label class="form-label" for="new-amount">Amount</label><input id="new-amount" type="number" step="0.01" min="0.01" name="amount" class="input" required></div>
                    <div><label class="form-label" for="new-desc">Description</label><input id="new-desc" type="text" name="description" class="input"></div>
                    <button class="btn-secondary">Add instalment</button>
                </form>
            </div>
        @endif
    </section>

    @can('payments.view')
    <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5 space-y-4">
        <h2 class="text-lg font-semibold text-slate-900">Payments received</h2>
        @if($canPay)
            <form method="POST" action="{{ route('clients.payments.store', $contract->client) }}" enctype="multipart/form-data" class="bg-slate-50 border border-slate-200 rounded-2xl p-4 grid grid-cols-2 md:grid-cols-4 xl:grid-cols-8 gap-3 items-end">
                @csrf
                <input type="hidden" name="contract_id" value="{{ $contract->id }}">
                <div><label class="form-label" for="pay-amount">Amount</label><input id="pay-amount" type="number" step="0.01" min="0" name="amount" value="{{ $next?->outstanding() }}" class="input" required></div>
                <div><label class="form-label" for="pay-date">Date</label><input id="pay-date" type="date" name="paid_at" value="{{ today()->toDateString() }}" class="input" required></div>
                <div><label class="form-label" for="pay-method">Method</label>
                    <select id="pay-method" name="method" class="input"><option value="">—</option><option value="bank transfer">Bank transfer</option><option value="cash">Cash</option><option value="cheque">Cheque</option><option value="card">Card</option><option value="other">Other</option></select>
                </div>
                <div><label class="form-label" for="pay-ref">Transaction ref.</label><input id="pay-ref" type="text" name="reference" class="input" maxlength="100"></div>
                <div><label class="form-label" for="pay-invoice">Invoice ref.</label><input id="pay-invoice" type="text" name="invoice_reference" class="input" maxlength="100"></div>
                <div><label class="form-label" for="pay-scan">Invoice scan</label><input id="pay-scan" type="file" name="invoice_scan" accept=".pdf,.jpg,.jpeg,.png" class="block w-full text-sm"></div>
                <div><label class="form-label" for="pay-branch">Branch</label>
                    <select id="pay-branch" name="branch_id" class="input"><option value="">Whole client</option>@foreach($contract->client->branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach</select>
                </div>
                <button class="btn-success">Record payment</button>
            </form>
        @endif
        @if($contract->payments->isEmpty())
            <p class="text-sm text-slate-500">No payments recorded against this contract.</p>
        @else
            <div class="relative overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-slate-600">
                        <tr>
                            <th class="px-4 py-2 text-left font-semibold">Date</th>
                            <th class="px-4 py-2 text-right font-semibold">Amount</th>
                            <th class="px-4 py-2 text-left font-semibold">Method</th>
                            <th class="px-4 py-2 text-left font-semibold">Transaction ref.</th>
                            <th class="px-4 py-2 text-left font-semibold">Invoice ref.</th>
                            <th class="px-4 py-2 text-left font-semibold">Branch</th>
                            <th class="px-4 py-2 text-left font-semibold">Scan</th>
                            @if($canPay)<th class="px-4 py-2"><span class="sr-only">Actions</span></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($contract->payments as $payment)
                            <tr class="border-t border-slate-100">
                                <td class="px-4 py-2">{{ $payment->paid_at?->format('Y-m-d') }}</td>
                                <td class="px-4 py-2 text-right">{{ Money::format($payment->amount) }}</td>
                                <td class="px-4 py-2 text-slate-600">{{ $payment->method ? ucfirst($payment->method) : '—' }}</td>
                                <td class="px-4 py-2 text-slate-600">{{ $payment->reference ?? '—' }}</td>
                                <td class="px-4 py-2 text-slate-600">{{ $payment->invoice_reference ?? '—' }}</td>
                                <td class="px-4 py-2 text-slate-600">{{ $payment->branch?->name ?? 'Whole client' }}</td>
                                <td class="px-4 py-2">
                                    @foreach($payment->attachments as $scan)
                                        <a href="{{ route('attachments.download', $scan) }}" class="text-indigo-700 hover:underline">View</a>
                                    @endforeach
                                    @if($canPay && $payment->attachments->isEmpty())
                                        <form method="POST" action="{{ route('attachments.store', ['type' => 'payments', 'id' => $payment->id]) }}" enctype="multipart/form-data">
                                            @csrf
                                            <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png" class="text-xs w-40" onchange="this.form.submit()" aria-label="Attach invoice scan">
                                        </form>
                                    @endif
                                </td>
                                @if($canPay)<td class="px-4 py-2">@include('payments.manage')</td>@endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
    @endcan

    <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5 space-y-3">
        <h2 class="text-lg font-semibold text-slate-900">Subscriptions under this contract</h2>
        @if($contract->subscriptions->isEmpty())
            <p class="text-sm text-slate-500">None linked.</p>
        @else
            <ul class="divide-y divide-slate-100 text-sm">
                @foreach($contract->subscriptions as $subscription)
                    <li class="py-2 flex flex-wrap items-center justify-between gap-2">
                        <span class="text-slate-900">{{ $subscription->product?->name }}{{ $subscription->plan ? ' · ' . $subscription->plan->name : '' }} · {{ $subscription->branch?->name ?? 'Whole client' }}</span>
                        <span class="text-slate-600">{{ $subscription->start_date?->format('Y-m-d') }} → {{ $subscription->end_date?->format('Y-m-d') }} · {{ Money::format($subscription->price) }}/{{ $subscription->term === 'annual' ? 'yr' : 'mo' }}
                            <span class="ml-2 inline-flex px-2 py-0.5 rounded-full text-xs font-semibold {{ \App\Models\ClientProductSubscription::statusBadge($subscription->calculated_status) }}">{{ \App\Models\ClientProductSubscription::statusLabel($subscription->calculated_status) }}</span>
                            @can('subscriptions.edit')<a href="{{ route('licenses.edit', $subscription) }}" class="ml-2 text-indigo-700 hover:underline">Open</a>@endcan
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @if($contract->terms)
        <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
            <h2 class="text-lg font-semibold text-slate-900 mb-2">Terms</h2>
            <p class="text-sm text-slate-700 whitespace-pre-line">{{ $contract->terms }}</p>
        </section>
    @endif

    @include('attachments.list', ['owner' => $contract, 'type' => 'contracts', 'canEdit' => $canEdit])

    @if($canEdit && $contract->payments->isEmpty())
        <form method="POST" action="{{ route('contracts.destroy', $contract) }}" onsubmit="return confirm('Delete contract {{ $contract->number }}?')" class="flex justify-end">
            @csrf @method('DELETE')
            <button class="text-sm text-rose-600 hover:underline">Delete contract</button>
        </form>
    @endif
</x-page>
