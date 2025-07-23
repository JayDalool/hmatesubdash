<x-app-layout>
  <x-slot name="header">
    <div class="bg-gradient-to-r from-indigo-500 via-purple-500 to-pink-500 px-6 py-4 rounded shadow text-white">
      <h2 class="text-xl font-semibold">{{ $branch->name }} — {{ $client->name }}</h2>
    </div>
  </x-slot>

  <div class="flex bg-gradient-to-br from-blue-50 via-white to-blue-100 min-h-screen">
    <!-- Sidebar -->
    <aside class="w-56 bg-white shadow py-6 px-4 space-y-4">
      <h2 class="text-lg font-bold">Branch Panel</h2>
      <nav class="space-y-2">
        <a href="{{ route('clients.show', $client) }}" class="block text-gray-600 hover:text-indigo-600 text-sm">Client Home</a>
        <a href="{{ route('branches.index', $client) }}" class="block text-gray-600 hover:text-indigo-600 text-sm">All Branches</a>
      </nav>
    </aside>

    <!-- Main Content -->
    <main class="flex-1 px-6 py-8 space-y-6">
      <!-- Branch Info -->
      <div class="bg-white rounded-lg shadow p-6 space-y-4">
        <div class="flex justify-between items-center">
          <h1 class="text-2xl font-semibold text-gray-800">{{ $branch->name }}</h1>
          <div class="flex gap-2">
            <a href="{{ route('branches.edit', [$client, $branch]) }}" class="bg-indigo-600 text-white px-4 py-2 rounded hover:bg-indigo-700 transition">Edit Branch</a>
            <form action="{{ route('branches.destroy', [$client, $branch]) }}" method="POST" onsubmit="return confirm('Delete this branch?')">
              @csrf @method('DELETE')
              <button type="submit" class="bg-red-500 text-white px-4 py-2 rounded hover:bg-red-600 transition">Delete</button>
            </form>
          </div>
        </div>
        <p class="text-sm text-gray-500"><strong>Location:</strong> {{ $branch->location ?? 'N/A' }}</p>
        <p class="text-sm text-gray-500"><strong>DB:</strong> {{ $branch->db_name }} @ {{ $branch->db_host }}</p>
        <p class="text-sm text-gray-500"><strong>Price/mo:</strong> ${{ number_format($branch->price_per_month, 2) }}</p>
        <p class="text-sm text-gray-500"><strong>Subscription:</strong> {{ $branch->subscription_start_date }} → {{ $branch->subscription_end_date ?? 'Ongoing' }}</p>
        @php
          $now = now();
          $end = $branch->subscription_end_date ? \Carbon\Carbon::parse($branch->subscription_end_date) : null;
          $status = !$end || $now->gt($end)
            ? ['Expired','bg-red-100 text-red-700']
            : ($now->diffInMonths($end) <= 3
                ? ['Expiring Soon','bg-yellow-100 text-yellow-700']
                : ['Active','bg-green-100 text-green-700']);
        @endphp
        <span class="inline-block px-3 py-1 rounded-full text-sm font-medium {{ $status[1] }}">
          {{ $status[0] }}
        </span>
      </div>

      <!-- Branch Contacts -->
      <div class="bg-white rounded-lg shadow p-6 space-y-4">
        <div class="flex justify-between items-center">
          <h2 class="text-lg font-semibold">Branch Contacts</h2>
          <button onclick="document.getElementById('contact-form').classList.toggle('hidden')" class="btn-primary">+ Add Contact</button>
        </div>

        <form id="contact-form" method="POST" action="{{ route('clients.contacts.store', $client) }}" class="hidden space-y-4">
          @csrf
          <input type="hidden" name="branch_id" value="{{ $branch->id }}">
          <div class="grid md:grid-cols-4 gap-4">
            <input name="name" type="text" class="input" placeholder="Name" required>
            <input name="email" type="email" class="input" placeholder="Email">
            <input name="phone" type="tel" class="input" placeholder="Phone">
            <input name="location" type="text" class="input" placeholder="Location">
          </div>
          <div class="text-right">
            <button type="submit" class="btn-primary">Save</button>
          </div>
        </form>

        <!-- Contact Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
          @forelse($branch->contacts as $c)
            <div class="bg-gray-50 rounded shadow p-4 space-y-2">
              <h4 class="font-semibold">{{ $c->name }}</h4>
              <p class="text-sm">{{ $c->email }}</p>
              <p class="text-sm">{{ $c->phone }}</p>
              <p class="text-xs italic">{{ $c->location }}</p>
              <div class="flex gap-2">
                <button onclick="document.getElementById('edit-contact-{{ $c->id }}').classList.toggle('hidden')" class="btn-secondary text-xs">✏️ Edit</button>
                <form method="POST" action="{{ route('contacts.destroy', $c) }}">
                  @csrf @method('DELETE')
                  <button onclick="return confirm('Delete this contact?')" class="btn-danger text-xs">🗑️ Delete</button>
                </form>
              </div>
              <form id="edit-contact-{{ $c->id }}" method="POST" action="{{ route('contacts.update', $c) }}" class="hidden mt-2 space-y-2">
                @csrf @method('PUT')
                <input name="name" value="{{ $c->name }}" class="input" required />
                <input name="email" value="{{ $c->email }}" class="input" />
                <input name="phone" value="{{ $c->phone }}" class="input" />
                <input name="location" value="{{ $c->location }}" class="input" />
                <div class="text-right">
                  <button type="submit" class="btn-primary text-sm">Update</button>
                </div>
              </form>
            </div>
          @empty
            <p class="text-gray-500">No contacts found for this branch.</p>
          @endforelse
        </div>
      </div>

      <!-- Branch Payments -->
      <div class="bg-white rounded-lg shadow p-6 space-y-4">
        <div class="flex justify-between items-center">
          <h2 class="text-lg font-semibold">💳 Branch Payments</h2>
          <button onclick="document.getElementById('payment-form').classList.toggle('hidden')" class="btn-primary">+ Add Payment</button>
        </div>

        <form id="payment-form" method="POST" action="{{ route('clients.payments.store', $client) }}" class="hidden space-y-4">
          @csrf
          <input type="hidden" name="branch_id" value="{{ $branch->id }}">
          <div class="grid md:grid-cols-4 gap-4">
            <input name="amount" type="number" step="0.01" class="input" placeholder="Amount" required>
            <input name="paid_at" type="date" class="input" value="{{ now()->toDateString() }}" required>
            <select name="method" class="input">
              <option value="cash">Cash</option>
              <option value="bank">Bank</option>
              <option value="online">Online</option>
            </select>
            <select name="frequency" class="input">
              <option value="monthly">Monthly</option>
              <option value="yearly">Yearly</option>
            </select>
          </div>
          <div class="text-right">
            <button type="submit" class="btn-primary">Save Payment</button>
          </div>
        </form>

        <div class="mt-4">
          <h3 class="font-medium text-sm text-gray-700 mb-2">Payment History</h3>
          @forelse($branch->payments as $payment)
            <div class="text-sm text-gray-600 border-b py-2 flex justify-between">
              <span>{{ $payment->paid_at }} — <strong>${{ number_format($payment->amount, 2) }}</strong> ({{ ucfirst($payment->method) }})</span>
              <span class="text-xs text-gray-500 italic">{{ ucfirst($payment->frequency) }}</span>
            </div>
          @empty
            <p class="text-sm text-gray-400">No payments found for this branch.</p>
          @endforelse
        </div>
      </div>
    </main>
  </div>

  <style>
    .btn-primary { @apply bg-indigo-600 text-white px-3 py-1.5 rounded hover:bg-indigo-700; }
    .btn-secondary { @apply bg-gray-200 text-gray-700 px-2 py-1 rounded hover:bg-gray-300; }
    .btn-danger { @apply bg-red-500 text-white px-2 py-1 rounded hover:bg-red-600; }
    .input { @apply w-full px-3 py-2 border border-gray-300 rounded focus:ring-2 focus:ring-indigo-500; }
  </style>
</x-app-layout>
