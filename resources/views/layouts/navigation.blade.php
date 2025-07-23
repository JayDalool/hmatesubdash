<nav class="bg-white border-b shadow-sm">
  <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
    <div class="flex justify-between h-16 items-center">

      <!-- Left: Logo + Navigation Links -->
      <div class="flex items-center space-x-8">
        <!-- Logo -->
        <a href="/" class="text-2xl font-extrabold text-indigo-600 tracking-tight">HMate</a>

        <!-- Navigation Links -->
        <div class="hidden sm:flex space-x-6">
          <a href="{{ route('clients.index') }}" class="text-gray-700 hover:text-indigo-600 font-medium transition">Clients</a>
          <!-- Add more links if needed -->
        </div>
      </div>

      <!-- Right: User Actions -->
      <div class="flex items-center space-x-4">
        <form method="POST" action="{{ route('logout') }}">
          @csrf
          <button type="submit" class="text-sm text-gray-600 hover:text-red-500 font-medium transition">Logout</button>
        </form>
      </div>
    </div>
  </div>
</nav>
