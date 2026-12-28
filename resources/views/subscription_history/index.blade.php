<x-app-layout>
  <x-slot name="header">
    <div class="bg-gradient-to-r from-indigo-500 via-purple-500 to-pink-500 px-6 py-4 rounded shadow text-white">
      <h2 class="text-xl font-semibold">Subscription Price History – {{ $client->name }}</h2>
    </div>
  </x-slot>

  <div class="max-w-6xl mx-auto py-8 px-4 space-y-8">
    <div><a href="{{ route('clients.show', $client) }}" class="btn-secondary inline-block">⬅ Back to Client</a></div>

    @can('subscriptions.edit')
    <div class="bg-white p-6 rounded-xl shadow-md space-y-4">
      <h3 class="text-lg font-semibold text-indigo-800">Add New Price Change</h3>
      <form action="{{ route('subscription-history.store', $client) }}" method="POST" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
        @csrf
        <div>
          <label for="branch_id" class="block text-sm font-medium text-gray-700">Branch (optional)</label>
          <select name="branch_id" id="branch_id" class="input mt-1 w-full">
            <option value="">-- Main client --</option>
            @foreach($client->branches as $b)
              <option value="{{ $b->id }}" {{ old('branch_id') == $b->id ? 'selected' : '' }}>
                {{ $b->name }}
              </option>
            @endforeach
          </select>
        </div>

        <div>
          <label for="new_price" class="block text-sm font-medium text-gray-700">New Price</label>
          <input id="new_price" name="new_price" type="number" step="0.01" required
                 class="input mt-1 w-full" placeholder="e.g. 99.99" />
        </div>

        <div class="md:col-span-2">
          <label for="reason" class="block text-sm font-medium text-gray-700">Reason</label>
          <textarea id="reason" name="reason" rows="2"
                    class="input mt-1 w-full resize-none" placeholder="Optional note..."></textarea>
        </div>

        <div class="md:col-span-4 flex justify-end gap-3">
          <a href="{{ route('clients.show', $client) }}" class="btn-secondary">Cancel</a>
          <button type="submit" class="btn-primary">💾 Save Change</button>
        </div>
      </form>
    </div>
    @endcan

    @if(session('success'))
      <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">
        {{ session('success') }}
      </div>
    @endif

    <div class="bg-white p-6 rounded-xl shadow-md">
      <h3 class="text-lg font-semibold text-indigo-800 mb-4">Change Log</h3>
      <div class="relative overflow-x-auto">
        <table class="min-w-full table-auto text-sm text-left text-gray-700">
          <thead class="bg-gray-100 text-gray-600">
            <tr>
              <th class="px-4 py-2 font-medium">Branch</th>
              <th class="px-4 py-2 font-medium">Old Price</th>
              <th class="px-4 py-2 font-medium">New Price</th>
              <th class="px-4 py-2 font-medium">Reason</th>
              <th class="px-4 py-2 font-medium">Changed At</th>
              @can('history.delete')
                <th class="px-4 py-2 font-medium"><span class="sr-only">Actions</span></th>
              @endcan
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-200">
            @forelse ($history as $entry)
              <tr>
                <td class="px-4 py-2">
                  {{ $entry->branch_id ? ($entry->branch->name ?? '—') : 'Main' }}
                </td>
                <td class="px-4 py-2">{{ \App\Support\Money::price($entry->old_price) }}</td>
                <td class="px-4 py-2 font-semibold text-green-700">{{ \App\Support\Money::price($entry->new_price) }}</td>
                <td class="px-4 py-2 text-gray-600">{{ $entry->reason ?? '—' }}</td>
                <td class="px-4 py-2 text-gray-500">
                  {{ \Carbon\Carbon::parse($entry->changed_at)->format('M d, Y H:i') }}
                </td>
                @can('history.delete')
                  <td class="px-4 py-2 text-right">
                    <form method="POST" action="{{ route('subscription-history.destroy', [$client, $entry]) }}"
                          onsubmit="return confirm('Delete this price change? The current price is not changed.')">
                      @csrf
                      @method('DELETE')
                      <button type="submit" class="btn-danger btn-sm">Delete</button>
                    </form>
                  </td>
                @endcan
              </tr>
            @empty
              <tr><td colspan="{{ auth()->user()->can('history.delete') ? 6 : 5 }}" class="text-center py-4 text-gray-400">No changes recorded yet.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <style>
    .input {
      @apply border border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm;
    }
    .btn-primary {
      @apply bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded font-medium transition;
    }
    .btn-secondary {
      @apply bg-gray-200 hover:bg-gray-300 text-gray-800 px-4 py-2 rounded font-medium transition;
    }
  </style>
</x-app-layout>
