<x-app-layout>
  <div class="flex bg-gray-50 min-h-screen">
    @include('layouts.sidebar')

    <div class="flex-1 min-w-0 p-6 space-y-6">
      <h1 class="text-2xl font-bold text-indigo-700">Subscription Management for {{ $entity->name }}</h1>

      <x-flash />

     @can('subscriptions.edit')
     <x-subscription-form :entity="$entity" :plans="$plans" :action="route('subscriptions.update', ['type' => $entity instanceof \App\Models\Branch ? 'branch' : 'client', 'id' => $entity->id])" />
     @else
     <p class="text-sm text-slate-500">Your role can view this subscription but not change it.</p>
     @endcan
    </div>
  </div>
</x-app-layout>
