<x-app-layout>
  <x-slot name="header">
    <div class="bg-gradient-to-r from-indigo-500 via-purple-500 to-pink-500 px-6 py-4 rounded shadow text-white">
      <h2 class="text-xl font-semibold">{{ $branch->name }} — {{ $client->name }}</h2>
    </div>
  </x-slot>

  <div class="flex bg-gradient-to-br from-blue-50 via-white to-blue-100 min-h-screen">
    <aside class="w-56 bg-white shadow py-6 px-4 space-y-4">
      <h2 class="text-lg font-bold">Branch Panel</h2>
      <nav class="space-y-2">
        <a href="{{ route('clients.show', $client) }}"
           class="block text-gray-600 hover:text-indigo-600 text-sm">Client Home</a>
        <a href="{{ route('branches.index', $client) }}"
           class="block text-gray-600 hover:text-indigo-600 text-sm">All Branches</a>
        <a href="#" class="block text-gray-600 hover:text-indigo-600 text-sm">Settings</a>
      </nav>
    </aside>

    <div class="flex-1 min-w-0 px-6 py-8 space-y-6">
      <div class="bg-white rounded-lg shadow hover:shadow-lg transform hover:scale-[1.02] transition p-6 space-y-4">
        <h1 class="text-2xl font-semibold text-gray-800">{{ $branch->name }}</h1>
        <p class="text-sm text-gray-500"><strong>Location:</strong> {{ $branch->location ?? 'N/A' }}</p>
        <p class="text-sm text-gray-500"><strong>DB Host:</strong> {{ $branch->db_host }}</p>
        <p class="text-sm text-gray-500"><strong>DB Name:</strong> {{ $branch->db_name }}</p>
        <p class="text-sm text-gray-500"><strong>Price/mo:</strong> {{ \App\Support\Money::price($branch->price_per_month) }}</p>
        <p class="text-sm text-gray-500"><strong>Sub Start:</strong> {{ $branch->subscription_start_date }}</p>
        <p class="text-sm text-gray-500"><strong>Sub End:</strong> {{ $branch->subscription_end_date ?? 'N/A' }}</p>

        @php
          $now = \Carbon\Carbon::now();
          $end = $branch->subscription_end_date ? \Carbon\Carbon::parse($branch->subscription_end_date) : null;
          if (!$end || $now->gt($end)) {
            $status = ['Expired','bg-red-100 text-red-700'];
          } elseif ($now->diffInMonths($end) <= 3) {
            $status = ['Expiring Soon','bg-yellow-100 text-yellow-700'];
          } else {
            $status = ['Active','bg-green-100 text-green-700'];
          }
        @endphp

        <span class="inline-block px-3 py-1 rounded-full text-sm font-medium {{ $status[1] }}">
          {{ $status[0] }}
        </span>

        <div class="mt-4 flex gap-2">
          <a href="{{ route('branches.edit', [$client, $branch]) }}"
             class="bg-indigo-600 text-white px-4 py-2 rounded hover:bg-indigo-700 transition">Edit Branch</a>
          @can('clients.delete')
          <form action="{{ route('branches.destroy', [$client, $branch]) }}" method="POST"
                onsubmit="return confirm('Are you sure?')">
            @csrf @method('DELETE')
            <button type="submit"
                    class="bg-red-500 text-white px-4 py-2 rounded hover:bg-red-600 transition">Delete Branch</button>
          </form>
          @endcan
        </div>
      </div>

      <div>
        <h2 class="text-lg font-semibold mb-4">Branch Contacts</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
          @forelse($branch->contacts as $contact)
            <div class="bg-white rounded-lg shadow p-4 space-y-2">
              <h3 class="font-semibold">{{ $contact->name }}</h3>
              <p class="text-sm text-gray-600">{{ $contact->email }}</p>
              <p class="text-sm text-gray-600">{{ $contact->phone }}</p>
              <p class="text-xs text-gray-500 italic">{{ $contact->location }}</p>
            </div>
          @empty
            <p class="text-gray-500">No contacts found for this branch.</p>
          @endforelse
        </div>
      </div>
    </div>
  </div>
</x-app-layout>
