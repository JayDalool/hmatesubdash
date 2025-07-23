<div class="space-y-8 mt-8">

  <!-- Create Note Form -->
  <form method="POST" action="{{ route('clients.notes.store', $client) }}" class="bg-white rounded-lg shadow p-4">
    @csrf
    <textarea name="note" rows="3" class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500 text-sm" placeholder="What's on your mind?" required></textarea>
    <div class="flex justify-end mt-2">
      <button type="submit" class="btn-primary">
        📝 Share
      </button>
    </div>
  </form>

  <!-- Notes Feed -->
  <div class="space-y-6">
    @foreach($client->notes()->with('user')->latest()->get() as $note)
      <div class="flex gap-4 p-4 bg-white rounded-lg shadow">
        <img src="{{ $note->user?->avatar_url ?? 'https://ui-avatars.com/api/?name=' . urlencode($note->user?->name ?? 'Guest') }}" class="h-10 w-10 rounded-full object-cover" alt="User Avatar">
        <div class="flex-1">
          <div class="flex justify-between items-center">
            <div>
              <span class="font-semibold">{{ $note->user?->name ?? 'Guest' }}</span>
              <span class="text-sm text-gray-500 ml-2">{{ $note->created_at->diffForHumans() }}</span>
            </div>
            <form method="POST" action="{{ route('notes.destroy', $note) }}">
              @csrf @method('DELETE')
              <button onclick="return confirm('Delete this note?')" class="btn-danger text-xs">Delete</button>
            </form>
          </div>
          <p class="mt-2 text-gray-700 whitespace-pre-wrap">{{ $note->note }}</p>
        </div>
      </div>
    @endforeach
  </div>
</div>

<style>
  .btn-primary {
    background-color: #6366f1;
    color: white;
    padding: 0.5rem 1rem;
    border-radius: 0.5rem;
    font-weight: 500;
    transition: background 0.2s ease-in-out;
  }

  .btn-primary:hover {
    background-color: #4f46e5;
  }

  .btn-danger {
    background-color: #ef4444;
    color: white;
    padding: 0.3rem 0.75rem;
    border-radius: 0.375rem;
    font-size: 0.75rem;
    transition: background 0.2s ease;
  }

  .btn-danger:hover {
    background-color: #dc2626;
  }
</style>
