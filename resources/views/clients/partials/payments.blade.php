<!-- Header -->
<div class="flex justify-between items-center mb-4">
  <div>
    <h2 class="text-2xl font-semibold text-gray-800">Payments</h2>
    <p class="text-gray-500 text-sm">Transaction records for this client.</p>
  </div>
  <button onclick="toggle('payment-form')" id="show-payment-form" class="btn-primary">
    <i class="ph-plus-bold mr-2"></i> Add Payment
  </button>
</div>

<!-- Add Payment Form -->
<form id="payment-form" class="hidden mt-4 bg-white rounded-xl shadow p-6 space-y-4" method="POST" action="{{ route('clients.payments.store', $client) }}">
  @csrf
  <div class="grid gap-4 md:grid-cols-3">
    <input name="amount" type="number" placeholder="Amount" class="input" required />
    <input name="paid_at" type="date" class="input" required />
    <input name="method" type="text" placeholder="Payment Method" class="input" />
  </div>
  <div class="text-right pt-2">
    <button type="submit" class="btn-primary">Save</button>
  </div>
</form>

<!-- Payments Table -->
<div class="mt-6 overflow-x-auto bg-white rounded-xl shadow">
  <table class="min-w-full table-auto text-sm text-left">
    <thead class="bg-gray-100 text-gray-600 uppercase tracking-wide text-xs">
      <tr>
        <th class="px-6 py-4">Amount</th>
        <th class="px-6 py-4">Date</th>
        <th class="px-6 py-4">Method</th>
        <th class="px-6 py-4 text-right">Actions</th>
      </tr>
    </thead>
    <tbody class="divide-y divide-gray-100">
      @foreach($client->payments as $payment)
        <tr class="hover:bg-gray-50">
          <td class="px-6 py-4">{{ \App\Support\Money::format($payment->amount, \App\Support\Money::paymentCurrency($payment)) }}</td>
          <td class="px-6 py-4">{{ $payment->paid_at?->format('Y-m-d') }}</td>
          <td class="px-6 py-4">{{ $payment->method }}</td>
          <td class="px-6 py-4 text-right space-x-2">
            <button onclick="toggle('payment-{{ $payment->id }}')" class="btn-filled text-xs">✏️ Edit</button>
            <form method="POST" action="{{ route('payments.destroy', $payment) }}" class="inline">
              @csrf @method('DELETE')
              <button type="submit" onclick="return confirm('Delete this payment?')" class="btn-filled bg-red-600 hover:bg-red-700 text-xs">🗑️ Delete</button>
            </form>
          </td>
        </tr>

        <!-- Inline Edit Form Row -->
        <tr id="payment-{{ $payment->id }}" class="hidden bg-gray-50">
          <td colspan="4" class="px-6 py-4">
            <form method="POST" action="{{ route('payments.update', $payment) }}" class="grid gap-4 md:grid-cols-3">
              @csrf @method('PUT')
              <input name="amount" value="{{ $payment->amount }}" class="input" required />
              <input name="paid_at" value="{{ $payment->paid_at?->format('Y-m-d') }}" class="input" required />
              <input name="method" value="{{ $payment->method }}" class="input" />
              <div class="md:col-span-3 text-right pt-2">
                <button type="submit" class="btn-primary">Update</button>
              </div>
            </form>
          </td>
        </tr>
      @endforeach
    </tbody>
  </table>
</div>

<style>
  .input {
    padding: 0.75rem;
    border: 1px solid #e5e7eb;
    border-radius: 0.5rem;
    width: 100%;
  }

  .input:focus {
    outline: none;
    border-color: #6366f1;
    box-shadow: 0 0 0 1px #6366f1;
  }

  .btn-primary {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0.45rem 1rem;
    background-color: #6366f1;
    color: white;
    border-radius: 0.5rem;
    font-weight: 500;
    transition: background-color 0.2s;
  }

  .btn-primary:hover {
    background-color: #4f46e5;
  }

  .btn-filled {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.4rem 0.7rem;
    font-size: 0.85rem;
    font-weight: 500;
    color: white;
    background-color: #6366f1;
    border-radius: 0.5rem;
    transition: background-color 0.2s ease-in-out, transform 0.1s ease;
  }

  .btn-filled:hover {
    background-color: #4f46e5;
    transform: translateY(-1px);
  }
</style>
