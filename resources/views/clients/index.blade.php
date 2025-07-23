<x-app-layout>
  <div class="flex bg-gradient-to-br from-blue-50 via-white to-blue-100 min-h-screen">
    <!-- Sidebar -->
    <aside class="w-56 bg-white shadow py-6 px-4 space-y-4">
      <h2 class="text-lg font-bold">Admin Panel</h2>
      <nav class="space-y-2">
        <a href="{{ route('dashboard') }}" class="block text-gray-600 hover:text-indigo-600 text-sm">Dashboard</a>
        <a href="{{ route('clients.index') }}" class="block text-gray-600 hover:text-indigo-600 text-sm">Clients</a>
        <a href="#" class="block text-gray-600 hover:text-indigo-600 text-sm">Settings</a>
      </nav>
    </aside>

    <!-- Main Content -->
    <main class="flex-1 px-6 py-8 space-y-6">
      <!-- Top Bar -->
        <div class="flex flex-wrap md:flex-nowrap justify-between items-center gap-3">
            <h1 class="text-2xl font-semibold text-blue-800">All Clients</h1>
            <div class="flex items-center w-full md:w-auto gap-2">
                <!-- Search Form -->
                <form method="GET" action="{{ route('dashboard') }}" class="flex items-center w-full md:w-auto gap-2">
                <input
                    type="text"
                    name="search"
                    placeholder="Search clients..."
                    value="{{ request('q') }}"
                    class="w-full md:w-64 px-3 py-2 rounded-md bg-white border border-gray-300 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 text-sm shadow-sm"
                />
                <button type="submit"
                        class="px-3 py-2 bg-indigo-600 text-white rounded hover:bg-indigo-700 text-sm">
                    Search
                </button>
                </form>

                <!-- Add Button -->
                <a href="{{ route('clients.create') }}"
                class="inline-flex items-center px-4 py-2 h-10 bg-indigo-600 text-white text-sm font-medium rounded-md shadow hover:bg-indigo-700 transition">
                + Add Client
                </a>
            </div>
        </div>


      <!-- Stats Cards -->
      <div class="flex flex-wrap gap-3">
        @php
          $statuses = [
            [
              'icon' => 'M17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m6-7a4 4 0 11-8 0a4 4 0 018 0z',
              'bg'   => 'indigo',
              'count'=> $clients->count(),
              'label'=> 'Total'
            ],
            [
              'icon' => 'M9 12l2 2l4-4m6 2a9 9 0 11-18 0a9 9 0 0118 0z',
              'bg'   => 'green',
              'count'=> $clients->where('status','Active')->count(),
              'label'=> 'Active'
            ],
            [
              'icon' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0a9 9 0 0118 0z',
              'bg'   => 'yellow',
              'count'=> $clients->where('status','Expiring Soon')->count(),
              'label'=> 'Expiring'
            ],
            [
              'icon' => 'M6 18L18 6M6 6l12 12',
              'bg'   => 'red',
              'count'=> $clients->where('status','Expired')->count(),
              'label'=> 'Expired'
            ],
          ];
        @endphp

        @foreach($statuses as $s)
          <div class="bg-{{ $s['bg'] }}-50 text-{{ $s['bg'] }}-700 flex-1 min-w-[140px] rounded-lg shadow px-4 py-3 flex items-center space-x-2">
            <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="{{ $s['icon'] }}" />
            </svg>
            <div>
              <h4 class="text-lg font-semibold leading-none">{{ $s['count'] }}</h4>
              <p class="text-xs">{{ $s['label'] }}</p>
            </div>
          </div>
        @endforeach
      </div>

      <!-- Client Grid -->
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        @foreach($clients as $client)
          <div class="bg-white rounded-lg shadow hover:shadow-lg transform hover:scale-[1.02] transition">
            <a href="{{ route('clients.show', $client) }}" class="block p-4 space-y-2">
              <div class="flex items-center space-x-3">
                @if($client->logo_path)
                  <img src="{{ asset('storage/'.$client->logo_path) }}" class="h-10 w-10 rounded-full object-cover" alt="Logo" />
                @else
                  <div class="h-10 w-10 rounded-full bg-gray-200 flex items-center justify-center text-sm font-bold">
                    {{ strtoupper(substr($client->name, 0, 1)) }}
                  </div>
                @endif
                <div>
                  <h3 class="text-md font-semibold text-gray-900">{{ $client->name }}</h3>
                  <p class="text-xs text-gray-500">{{ $client->db_host }}</p>
                </div>
              </div>

              <div class="text-xs text-gray-600 space-y-[2px]">
                <p><strong>Start:</strong> {{ $client->subscription_start_date }}</p>
                <p><strong>End:</strong> {{ $client->subscription_end_date ?? 'N/A' }}</p>
                <p><strong>Price/mo:</strong> ${{ $client->price_per_month }}</p>
              </div>

              @php
                $now = \Carbon\Carbon::now();
                $end = $client->subscription_end_date ? \Carbon\Carbon::parse($client->subscription_end_date) : null;
                $status = !$end || $now->gt($end)
                  ? ['Expired','bg-red-100 text-red-700']
                  : ($now->diffInMonths($end) <= 3
                      ? ['Expiring','bg-yellow-100 text-yellow-700']
                      : ['Active','bg-green-100 text-green-700']);
              @endphp
              <span class="inline-block px-2 py-0.5 text-[10px] font-semibold rounded {{ $status[1] }}">
                {{ $status[0] }}
              </span>
            </a>

            <div class="flex justify-end gap-2 p-2 bg-gray-50">
                <a href="{{ route('clients.edit', $client) }}"
                    class="inline-flex items-center px-3 py-1.5 bg-indigo-500 text-white text-xs font-medium rounded hover:bg-indigo-600 transition">
                    ✏️ Edit
                </a>
                <form action="{{ route('clients.destroy', $client) }}" method="POST" onsubmit="return confirm('Are you sure?')">
                    @csrf @method('DELETE')
                    <button type="submit"
                            class="inline-flex items-center px-3 py-1.5 bg-red-500 text-white text-xs font-medium rounded hover:bg-red-600 transition">
                    🗑️ Delete
                    </button>
                </form>
            </div>

          </div>
        @endforeach
      </div>
    </main>
  </div>
</x-app-layout>
