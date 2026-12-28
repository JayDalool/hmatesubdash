<x-app-layout>
  <x-slot name="header">
    <div class="bg-gradient-to-r from-indigo-500 via-purple-500 to-pink-500 px-6 py-4 rounded shadow text-white">
      <h2 class="text-xl font-semibold">Edit Branch — {{ $branch->name }}</h2>
    </div>
  </x-slot>

  <div class="max-w-4xl mx-auto py-10 px-6 space-y-6">
    <form method="POST" action="{{ route('branches.update', [$client, $branch]) }}" class="bg-white p-6 rounded shadow space-y-4">
      @csrf
      @method('PUT')

      <div class="grid md:grid-cols-2 gap-4">
        <div>
          <label for="name" class="block text-sm font-medium text-gray-700">Branch Name</label>
          <input id="name" name="name" type="text" value="{{ old('name', $branch->name) }}" required class="input" />
        </div>
        <div>
          <label for="location" class="block text-sm font-medium text-gray-700">Location</label>
          <input id="location" name="location" type="text" value="{{ old('location', $branch->location) }}" class="input" />
        </div>
        @can('credentials.edit')
        <div>
          <label for="db_host" class="block text-sm font-medium text-gray-700">DB Host</label>
          <input id="db_host" name="db_host" type="text" value="{{ old('db_host', $branch->db_host) }}" class="input" />
        </div>
        @endcan
        <p class="md:col-span-2 text-sm text-gray-500">
          The branch's plan, price and dates are on its Subscription tab.
        </p>
      </div>

      <div class="flex justify-end space-x-3">
        <a href="{{ route('branches.index', $client) }}" class="btn-secondary">Cancel</a>
        <button type="submit" class="btn-primary">Save Changes</button>
      </div>
    </form>
  </div>

  <style>
    .input {
      @apply mt-1 w-full px-3 py-2 border border-gray-300 rounded shadow-sm focus:ring-2 focus:ring-indigo-500;
    }
    .btn-primary {
      @apply bg-indigo-600 text-white px-4 py-2 rounded hover:bg-indigo-700;
    }
    .btn-secondary {
      @apply bg-gray-200 text-gray-800 px-4 py-2 rounded hover:bg-gray-300;
    }
  </style>
</x-app-layout>
