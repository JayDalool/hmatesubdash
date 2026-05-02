@props(['branch'])

<form method="POST"
      action="{{ route('branches.db.update', ['client' => $branch->client_id, 'branch' => $branch->id]) }}"
      class="space-y-6 bg-white p-8 rounded-lg shadow-lg max-w-xl mx-auto">

  @csrf
  @method('PUT')

  <h2 class="text-xl font-semibold text-gray-700">Branch Database Credentials</h2>

  <div>
    <label class="block text-sm font-medium text-gray-700">DB Host</label>
    <input type="text" name="db_host" value="{{ $branch->db_host }}" class="input w-full" required>
  </div>

  <div>
    <label class="block text-sm font-medium text-gray-700">DB Port</label>
    <input type="text" name="db_port" value="{{ $branch->db_port }}" class="input w-full" placeholder="e.g. 3306" required>
  </div>

  <div>
    <label class="block text-sm font-medium text-gray-700">DB Name</label>
    <input type="text" name="db_name" value="{{ $branch->db_name }}" class="input w-full" required>
  </div>

  <div>
    <label class="block text-sm font-medium text-gray-700">DB Username</label>
    <input type="text" name="db_username" value="{{ $branch->db_username }}" class="input w-full" required>
  </div>

  <div>
    <label class="block text-sm font-medium text-gray-700">DB Password</label>
    <input type="password" name="db_password" class="input w-full" autocomplete="new-password">
    <p class="mt-1 text-xs text-gray-500">Leave blank to keep the current password.</p>
  </div>

  <div class="flex justify-end">
    <button type="submit" class="btn-primary">💾 Save DB Info</button>
  </div>
</form>
