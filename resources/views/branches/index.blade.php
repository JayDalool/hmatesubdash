<x-app-layout>
  <x-slot name="header">
    <div class="bg-gradient-to-r from-sky-600 via-indigo-600 to-purple-600 py-4 px-6 rounded shadow text-white">
      <h2 class="font-bold text-xl">Branches for {{ $client->name }}</h2>
    </div>
  </x-slot>

  <div class="py-8 bg-gray-50 min-h-screen">
    <div class="max-w-6xl mx-auto px-4 space-y-6">
      <x-flash />
      <div class="flex justify-between items-center">
        @can('clients.edit')
        <a href="{{ route('branches.create', $client) }}"
           class="inline-flex items-center px-4 py-2 bg-indigo-600 text-white rounded-md shadow hover:bg-indigo-700 transition text-sm font-medium">
          + Add Branch
        </a>
        @endcan
        <a href="{{ route('dashboard') }}"
           class="inline-flex items-center px-4 py-2 bg-gray-200 text-gray-800 rounded-md shadow hover:bg-gray-300 transition text-sm font-medium">
          ← Back to Dashboard
        </a>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        @forelse($client->branches as $branch)
          <div class="bg-white rounded-lg shadow hover:shadow-lg transform hover:scale-[1.02] transition">
            <a href="{{ route('branches.show', [$client, $branch]) }}" class="block p-4 space-y-2">
              <h3 class="text-md font-semibold text-gray-900">{{ $branch->name }}</h3>
              @php $subscription = $branch->primarySubscription(); @endphp
              <div class="text-xs text-gray-600 space-y-[2px]">
                <p><strong>Start:</strong> {{ $subscription?->start_date?->toDateString() ?? 'N/A' }}</p>
                <p><strong>End:</strong> {{ $subscription?->end_date?->toDateString() ?? 'N/A' }}</p>
                <p><strong>Price:</strong> {{ \App\Support\Money::price($subscription?->price) }}{{ $subscription?->term === 'annual' ? '/yr' : '/mo' }}</p>
                @can('credentials.view')
                <p><strong>DB:</strong> {{ $branch->db_name }} @ {{ $branch->db_host }}</p>
                @endcan
              </div>

              @php
                $statusKey = $branch->subscriptionStatus();
                $status = [\App\Models\ClientProductSubscription::statusLabel($statusKey), \App\Models\ClientProductSubscription::statusBadge($statusKey)];
              @endphp

              <span class="inline-block px-2 py-0.5 text-[10px] font-semibold rounded {{ $status[1] }}">
                {{ $status[0] }}
              </span>
            </a>

            <div class="flex justify-end gap-2 p-2 bg-gray-50">
              @can('clients.edit')
              <a href="{{ route('branches.edit', [$client, $branch]) }}"
                 class="inline-flex items-center px-3 py-1.5 bg-indigo-500 text-white text-xs font-medium rounded hover:bg-indigo-600 transition">
                ✏️ Edit
              </a>
              @endcan
              @can('clients.delete')
              <form action="{{ route('branches.destroy', [$client, $branch]) }}" method="POST"
                    onsubmit="return confirm('Delete this branch?')">
                @csrf @method('DELETE')
                <button type="submit"
                        class="inline-flex items-center px-3 py-1.5 bg-red-500 text-white text-xs font-medium rounded hover:bg-red-600 transition">
                  🗑️ Delete
                </button>
              </form>
              @endcan
              <a href="{{ route('branches.show', [$client, $branch]) }}"
                 class="inline-flex items-center px-3 py-1.5 bg-blue-500 text-white text-xs font-medium rounded hover:bg-blue-600 transition">
                🔍 View
              </a>
            </div>
          </div>
        @empty
          <p class="text-gray-500">No branches found for this client.</p>
        @endforelse
      </div>
    </div>
  </div>
</x-app-layout>
