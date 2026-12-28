<!-- Payments Section Header -->
<div class="flex justify-between items-center mb-4">
  <div>
    <h2 class="text-2xl font-semibold text-gray-800">Branch Payments</h2>
    <p class="text-gray-500 text-sm">Transaction records for this branch.</p>
  </div>
  @can('payments.edit')
  <button onclick="toggle('payment-form')" id="show-payment-form" class="btn-primary">
    ➕ Add Payment
  </button>
  @endcan
</div>

<!-- Add Payment Form -->
@can('payments.edit')
<form id="payment-form" class="hidden mt-4 bg-white rounded-xl shadow p-6 space-y-4"
      method="POST" action="{{ route('clients.payments.store', $client) }}">
  @csrf
  <input type="hidden" name="branch_id" value="{{ $branch->id }}">
  <div class="grid gap-4 md:grid-cols-3">
    <input name="amount" type="number" placeholder="Amount" class="input" required />
    <input name="paid_at" type="date" class="input" value="{{ now()->toDateString() }}" required />
    <select name="method" class="input">
      <option value="cash">Cash</option>
      <option value="bank">Bank</option>
      <option value="online">Online</option>
    </select>
  </div>
  <div class="text-right pt-2">
    <button type="submit" class="btn-success">💾 Save Payment</button>
  </div>
</form>
@endcan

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
      @foreach($branch->payments as $payment)
        <tr class="hover:bg-gray-50">
          <td class="px-6 py-4">{{ \App\Support\Money::format($payment->amount, \App\Support\Money::paymentCurrency($payment)) }}</td>
          <td class="px-6 py-4">{{ $payment->paid_at?->format('Y-m-d') }}</td>
          <td class="px-6 py-4">{{ ucfirst($payment->method) }}</td>
          <td class="px-6 py-4 text-right space-x-2">
            @can('payments.edit')
            <button onclick="toggle('payment-{{ $payment->id }}')" class="btn-blue text-xs">✏️ Edit</button>
            <form method="POST" action="{{ route('payments.destroy', $payment) }}" class="inline">
              @csrf @method('DELETE')
              <button type="submit" onclick="return confirm('Delete this payment?')" class="btn-danger text-xs">🗑️ Delete</button>
            </form>
            @endcan
          </td>
        </tr>

        @can('payments.edit')
        <!-- Inline Edit Form Row -->
        <tr id="payment-{{ $payment->id }}" class="hidden bg-gray-50">
          <td colspan="4" class="px-6 py-4">
            <form method="POST" action="{{ route('payments.update', $payment) }}" class="grid gap-4 md:grid-cols-3">
              @csrf @method('PUT')
              <input name="amount" value="{{ $payment->amount }}" class="input" required />
              <input name="paid_at" value="{{ $payment->paid_at?->format('Y-m-d') }}" class="input" required />
              <select name="method" class="input">
                <option value="cash" {{ $payment->method === 'cash' ? 'selected' : '' }}>Cash</option>
                <option value="bank" {{ $payment->method === 'bank' ? 'selected' : '' }}>Bank</option>
                <option value="online" {{ $payment->method === 'online' ? 'selected' : '' }}>Online</option>
              </select>
              <div class="md:col-span-3 text-right pt-2">
                <button type="submit" class="btn-primary">Update</button>
              </div>
            </form>
          </td>
        </tr>
        @endcan
      @endforeach
    </tbody>
  </table>
</div>
<script>
  function toggle(id) {
    const el = document.getElementById(id);
    if (el) el.classList.toggle('hidden');
  }
</script>
<style>
  .input {
    @apply w-full px-3 py-2 border border-gray-300 rounded focus:ring-2 focus:ring-indigo-500;
  }
  .btn-primary {
    @apply bg-indigo-600 text-white px-4 py-2 rounded hover:bg-indigo-700 font-medium;
  }
  .btn-blue {
    @apply bg-blue-500 text-white px-3 py-1 rounded hover:bg-blue-600;
  }
  .btn-success {
    @apply bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700 font-medium;
  }
  .btn-danger {
    @apply bg-red-600 text-white px-3 py-1 rounded hover:bg-red-700;
  }
</style>
