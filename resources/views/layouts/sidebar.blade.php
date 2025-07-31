{{-- resources/views/layouts/sidebar.blade.php --}}
<aside class="w-64 bg-gray-800 text-white p-6 space-y-4">
  <h2 class="text-xl font-bold">Admin Panel</h2>
  <nav class="space-y-2">
    <a href="{{ route('clients.index') }}" class="block hover:underline">Clients</a>
    <a href="#" class="block hover:underline">Subscriptions</a>
    <a href="#" class="block hover:underline">Settings</a>
  </nav>
</aside>
