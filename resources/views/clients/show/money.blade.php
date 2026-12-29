{{-- Payments (payments.view) with the record-payment form (payments.edit); contracts and quotations (commercial.view). --}}
@use('App\Support\Money')
<div class="grid grid-cols-1 gap-4">
    @isset($page['payments'])
        @php
            $payments = $page['payments']['rows'];
            // Refilled only for a refused record-payment form, not for another form's errors. A tampered
            // list (amount[]=x) is no value to show.
            $old = fn (string $key, $default = null) => old('_form') === 'payment' ? (is_scalar($v = old($key, $default)) ? $v : null) : $default;
        @endphp
        <section class="{{ $card }}" aria-labelledby="payments-heading">
            <div class="flex flex-wrap items-center gap-2">
                <h2 id="payments-heading" class="text-sm font-semibold">Payments</h2>
                @can('payments.edit')
                    <button type="button" class="btn-primary btn-sm ml-auto" @click="paying = ! paying" :aria-expanded="paying.toString()" aria-controls="payment-form">
                        @include('dashboard.icon', ['name' => 'plus', 'class' => 'h-3.5 w-3.5'])Record payment
                    </button>
                @endcan
            </div>
            <p class="mb-2 mt-0.5 text-[13px] text-gray-600">{{ Money::formatTotals($page['payments']['year']) }} received in {{ today()->year }}</p>

            @can('payments.edit')
                <form id="payment-form" method="POST" action="{{ route('clients.payments.store', $client) }}" enctype="multipart/form-data"
                      x-show="paying" @if(! $paying) style="display: none" @endif
                      class="mb-4 grid grid-cols-1 gap-3 rounded-lg border border-black/[.08] bg-gray-50 p-3 sm:grid-cols-2 lg:grid-cols-4">
                    @csrf
                    <input type="hidden" name="_form" value="payment">
                    <div>
                        <label for="payment-amount" class="{{ $label }}">Amount</label>
                        <input id="payment-amount" name="amount" type="number" step="0.01" min="0.01" max="99999999.99" value="{{ $old('amount') }}" class="{{ $input }}" required>
                    </div>
                    <div>
                        <label for="payment-paid-at" class="{{ $label }}">Paid on</label>
                        <input id="payment-paid-at" name="paid_at" type="date" value="{{ $old('paid_at', now()->toDateString()) }}" class="{{ $input }}" required>
                    </div>
                    <div>
                        <label for="payment-method" class="{{ $label }}">Method</label>
                        <select id="payment-method" name="method" class="{{ $input }}">
                            @include('payments.method-options', ['current' => $old('method')])
                        </select>
                    </div>
                    @can('commercial.view')
                        <div>
                            <label for="payment-contract" class="{{ $label }}">Contract</label>
                            <select id="payment-contract" name="contract_id" class="{{ $input }}">
                                <option value="">No contract</option>
                                @foreach($client->contracts as $contract)
                                    <option value="{{ $contract->id }}" @selected((string) $old('contract_id') === (string) $contract->id)>{{ $contract->number }} ({{ $contract->statusLabel() }})</option>
                                @endforeach
                            </select>
                        </div>
                    @endcan
                    <div>
                        <label for="payment-invoice" class="{{ $label }}">Invoice reference</label>
                        <input id="payment-invoice" name="invoice_reference" type="text" maxlength="100" value="{{ $old('invoice_reference') }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label for="payment-reference" class="{{ $label }}">Transaction reference</label>
                        <input id="payment-reference" name="reference" type="text" maxlength="100" value="{{ $old('reference') }}" class="{{ $input }}">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="payment-scan" class="{{ $label }}">Invoice scan (optional)</label>
                        <input id="payment-scan" name="invoice_scan" type="file" accept=".pdf,.jpg,.jpeg,.png" class="block w-full text-sm text-gray-700">
                    </div>
                    <div class="flex items-end gap-2 sm:col-span-2 lg:col-span-4">
                        <button type="submit" class="btn-primary btn-sm">Save payment</button>
                        <button type="button" class="btn-secondary btn-sm" @click="paying = false">Cancel</button>
                    </div>
                </form>
            @endcan

            @if($payments->isEmpty())
                <p class="text-[13px] text-gray-600">No payments recorded for this client.</p>
            @else
                <div class="{{ $tableWrap }}">
                    <table class="{{ $table }}">
                        <thead>
                            <tr><th>Date</th><th class="!text-right">Amount</th><th>Method</th><th>Invoice</th><th>Reference</th><th>For</th><th><span class="sr-only">Scan</span></th>@can('payments.edit')<th><span class="sr-only">Edit</span></th>@endcan</tr>
                        </thead>
                        <tbody>
                            @foreach($payments as $payment)
                                <tr>
                                    <td class="whitespace-nowrap">{{ $date($payment->paid_at) }}</td>
                                    <td class="whitespace-nowrap text-right tabular-nums">{{ Money::format($payment->amount, Money::paymentCurrency($payment)) }}</td>
                                    <td>{{ $payment->method ? (\App\Models\Payment::METHODS[$payment->method] ?? ucfirst($payment->method)) : '—' }}</td>
                                    <td>{{ $payment->invoice_reference ?: '—' }}</td>
                                    <td>{{ $payment->reference ?: '—' }}</td>
                                    <td>
                                        @if($payment->contract)
                                            @can('commercial.view')
                                                <a href="{{ route('contracts.show', $payment->contract) }}" class="{{ $link }}">{{ $payment->contract->number }}</a>
                                            @else
                                                {{ $payment->contract->number }}
                                            @endcan
                                        @elseif($payment->subscription)
                                            {{ $payment->subscription->product?->name }}{{ $payment->subscription->plan ? ' ' . $payment->subscription->plan->name : '' }}{{ $payment->subscription->branch ? ' · ' . $payment->subscription->branch->name : '' }}
                                        @elseif($payment->branch)
                                            {{ $payment->branch->name }}
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap">
                                        @foreach($payment->attachments as $scan)
                                            <a href="{{ route('attachments.download', $scan) }}" class="{{ $link }}">Scan<span class="sr-only">: {{ $scan->original_name }}</span></a>
                                        @endforeach
                                    </td>
                                    @can('payments.edit')
                                        <td class="text-right">@include('payments.manage')</td>
                                    @endcan
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endisset

    @isset($page['commercial'])
        @include('clients.partials.commercial', ['client' => $client])
    @endisset
</div>
