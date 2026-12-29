{{-- The branch's payments (branch page, Payments tab, payments.view). Adding, editing and deleting need payments.edit. --}}
@use('App\Support\Money')
@php
    // A refused add, or a refused edit of one payment, opens again with what was typed; the rest stay closed.
    $refusedAdd = old('_form') === 'payment';
    $refusedEdit = $branch->payments->first(fn ($payment) => old('_form') === "payment-{$payment->id}")?->id;
@endphp
<div class="space-y-3" x-data="{ adding: @js($refusedAdd), editing: @js($refusedEdit) }">
    <div class="flex flex-wrap items-end gap-2">
        <div class="min-w-0">
            <h2 class="text-sm font-semibold">Payments</h2>
            <p class="mt-0.5 text-[13px] text-gray-600">Transaction records for this branch.</p>
        </div>
        @can('payments.edit')
            <button type="button" id="show-payment-form" class="btn-primary btn-sm ml-auto" @click="adding = ! adding; adding && $nextTick(() => $refs.paymentAmount.focus())" :aria-expanded="adding.toString()" aria-controls="payment-form">
                @include('dashboard.icon', ['name' => 'plus', 'class' => 'h-3.5 w-3.5'])Add payment
            </button>
        @endcan
    </div>

    @can('payments.edit')
        <form id="payment-form" method="POST" action="{{ route('clients.payments.store', $client) }}" x-show="adding" @unless($refusedAdd) style="display: none" @endunless
              class="grid grid-cols-1 gap-3 rounded-[10px] border border-black/[.08] bg-white p-3 sm:grid-cols-3 sm:p-4">
            @csrf
            <input type="hidden" name="_form" value="payment">
            <input type="hidden" name="branch_id" value="{{ $branch->id }}">
            <div>
                <label for="payment-amount" class="{{ $label }}">Amount</label>
                <input id="payment-amount" x-ref="paymentAmount" name="amount" type="number" step="0.01" min="0.01" max="99999999.99" value="{{ $oldFor('payment', 'amount') }}" class="{{ $input }}" required>
            </div>
            <div>
                <label for="payment-paid-at" class="{{ $label }}">Paid on</label>
                <input id="payment-paid-at" name="paid_at" type="date" value="{{ $refusedAdd ? $oldFor('payment', 'paid_at') : now()->toDateString() }}" class="{{ $input }}" required>
            </div>
            <div>
                <label for="payment-method" class="{{ $label }}">Method</label>
                <select id="payment-method" name="method" class="{{ $input }}">
                    @include('payments.method-options', ['current' => $oldFor('payment', 'method')])
                </select>
            </div>
            <div class="flex gap-2 sm:col-span-3">
                <button type="submit" class="btn-primary btn-sm">Save payment</button>
                <button type="button" class="btn-secondary btn-sm" @click="adding = false">Cancel</button>
            </div>
        </form>
    @endcan

    <x-list.table :caption="'Payments of ' . $branch->name">
        <x-slot:head>
            <th scope="col">Date</th>
            <th scope="col" class="!text-right">Amount</th>
            <th scope="col">Method</th>
            @can('payments.edit')
                <th scope="col"><span class="sr-only">Actions</span></th>
            @endcan
        </x-slot:head>

        @forelse($branch->payments as $payment)
            <tr>
                <td data-cell="main">{{ $payment->paid_at?->format('j M Y') ?? '—' }}</td>
                <td data-cell="status" class="text-right tabular-nums max-sm:!text-[13px] max-sm:!text-gray-900">{{ Money::format($payment->amount, Money::paymentCurrency($payment)) }}</td>
                <td>{{ $payment->method ? (\App\Models\Payment::METHODS[$payment->method] ?? ucfirst($payment->method)) : '—' }}</td>
                @can('payments.edit')
                    <td class="text-right">
                        <span class="inline-flex items-center gap-2.5">
                            <button type="button" class="{{ $link }}" @click="editing = editing === {{ $payment->id }} ? null : {{ $payment->id }}"
                                    :aria-expanded="(editing === {{ $payment->id }}).toString()" aria-controls="payment-{{ $payment->id }}">Edit<span class="sr-only">: payment of {{ $payment->paid_at?->format('j M Y') }}</span></button>
                            <form method="POST" action="{{ route('payments.destroy', $payment) }}" onsubmit="return confirm('Delete this payment?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="{{ $danger }}">Delete<span class="sr-only">: payment of {{ $payment->paid_at?->format('j M Y') }}</span></button>
                            </form>
                        </span>
                    </td>
                @endcan
            </tr>
            @can('payments.edit')
                @php
                    $editForm = "payment-{$payment->id}";
                    $edited = $refusedEdit === $payment->id;
                    $editValue = fn (string $key, $stored) => $edited ? $oldFor($editForm, $key) : $stored;
                @endphp
                <tr x-show="editing === {{ $payment->id }}" @unless($edited) x-cloak @endunless>
                    <td colspan="4" data-cell="main" class="!whitespace-normal max-sm:!basis-full">
                        <form id="payment-{{ $payment->id }}" method="POST" action="{{ route('payments.update', $payment) }}" class="grid grid-cols-1 gap-2 py-1 sm:grid-cols-3">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="_form" value="{{ $editForm }}">
                            <input name="amount" type="number" step="0.01" min="0.01" max="99999999.99" value="{{ $editValue('amount', $payment->amount) }}" class="{{ $input }}" required aria-label="Amount">
                            <input name="paid_at" type="date" value="{{ $editValue('paid_at', $payment->paid_at?->format('Y-m-d')) }}" class="{{ $input }}" required aria-label="Paid on">
                            <select name="method" class="{{ $input }}" aria-label="Method">
                                @include('payments.method-options', ['current' => $editValue('method', $payment->method)])
                            </select>
                            <div class="flex gap-2 sm:col-span-3">
                                <button type="submit" class="btn-primary btn-sm">Update</button>
                                <button type="button" class="btn-secondary btn-sm" @click="editing = null">Cancel</button>
                            </div>
                        </form>
                    </td>
                </tr>
            @endcan
        @empty
            <x-list.empty :colspan="auth()->user()->can('payments.edit') ? 4 : 3">No payments recorded for this branch.</x-list.empty>
        @endforelse
    </x-list.table>
</div>
