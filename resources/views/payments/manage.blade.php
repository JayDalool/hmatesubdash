{{-- Edit and delete for one payment ($payment), for users who can edit payments. --}}
@can('payments.edit')
<details class="text-sm">
    <summary class="cursor-pointer text-indigo-700 hover:underline">Edit</summary>
    <form method="POST" action="{{ route('payments.update', $payment) }}" class="mt-2 grid gap-2 sm:grid-cols-3">
        @csrf @method('PUT')
        <input name="amount" type="number" step="0.01" min="0" value="{{ $payment->amount }}" class="input" required aria-label="Amount">
        <input name="paid_at" type="date" value="{{ $payment->paid_at?->format('Y-m-d') }}" class="input" required aria-label="Paid on">
        <select name="method" class="input" aria-label="Method">
            <option value="">No method</option>
            @foreach(['cash' => 'Cash', 'bank' => 'Bank', 'online' => 'Online'] as $value => $label)
                <option value="{{ $value }}" @selected($payment->method === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <input name="reference" type="text" maxlength="100" value="{{ $payment->reference }}" placeholder="Transaction ref." class="input" aria-label="Transaction reference">
        <input name="invoice_reference" type="text" maxlength="100" value="{{ $payment->invoice_reference }}" placeholder="Invoice ref." class="input" aria-label="Invoice reference">
        <button type="submit" class="btn-primary btn-sm">Save</button>
    </form>
    <form method="POST" action="{{ route('payments.destroy', $payment) }}" onsubmit="return confirm('Delete this payment?')" class="mt-2">
        @csrf @method('DELETE')
        <button type="submit" class="text-rose-600 hover:underline">Delete payment</button>
    </form>
</details>
@endcan
