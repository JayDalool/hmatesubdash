<x-app-layout>
  <div class="flex bg-gray-50 min-h-screen">
    @include('layouts.sidebar')

    <div class="flex-1 min-w-0 p-6 space-y-6">
      <h1 class="text-2xl font-bold text-indigo-700">Subscription Management for {{ $branch->name }}</h1>

      @if(session('success'))
        <div class="bg-green-100 text-green-800 p-3 rounded">{{ session('success') }}</div>
      @endif

      <x-subscription-form :entity="$branch" :plans="$plans" :action="route('branches.subscription.update', $branch)" />
    </div>
  </div>
</x-app-layout>
