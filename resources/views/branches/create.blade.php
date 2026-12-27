<x-app-layout>
  <x-slot name="header">
    <div class="bg-gradient-to-r from-sky-600 via-indigo-600 to-purple-600 py-4 px-6 rounded shadow text-white flex justify-between items-center">
      <h2 class="font-bold text-xl">➕ Add Branch for {{ $client->name }}</h2>
      <a href="{{ route('branches.index', $client) }}"
         class="bg-white text-indigo-600 px-3 py-1.5 text-sm font-medium rounded hover:bg-indigo-50 transition">
        ← Back
      </a>
    </div>
  </x-slot>

  <div class="py-10 bg-gray-50 min-h-screen">
    <div class="max-w-3xl mx-auto bg-white rounded-xl shadow-lg p-8 space-y-6">
      <form method="POST" action="{{ route('branches.store', $client) }}">
        @csrf
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Branch Name</label>
            <input name="name" type="text" required class="input w-full"/>
          </div>
          <p class="md:col-span-2 text-sm text-gray-500">
            Set the branch's plan, price and dates on its Subscription tab after saving.
          </p>

          @can('credentials.edit')
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">DB Name</label>
            <input name="db_name" type="text" value="{{ old('db_name') }}" required class="input w-full"/>
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">DB Host</label>
            <input name="db_host" type="text" value="{{ old('db_host') }}" required class="input w-full"/>
          </div>
          @endcan
        </div>

        <div class="flex justify-end gap-4 mt-6">
          <a href="{{ route('branches.index', $client) }}"
             class="px-4 py-2 rounded-md bg-gray-200 text-gray-800 hover:bg-gray-300 transition text-sm font-medium">
            Cancel
          </a>
          <button type="submit"
                  class="px-4 py-2 rounded-md bg-indigo-600 text-white hover:bg-indigo-700 transition text-sm font-medium">
            💾 Save Branch
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- Tailwind Input Style Shortcut -->
  <style>
    .input {
      @apply border border-gray-300 rounded-md shadow-sm p-2 focus:ring-indigo-500 focus:border-indigo-500;
    }
  </style>
</x-app-layout>
