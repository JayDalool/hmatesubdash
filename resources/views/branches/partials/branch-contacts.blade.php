<!-- Section Header -->
<div class="flex justify-between items-center mb-4">
  <div>
    <h2 class="text-2xl font-semibold text-gray-800">Branch Contacts</h2>
    <p class="text-gray-500 text-sm">People associated with this branch.</p>
  </div>
  @can('clients.edit')
  <button onclick="toggle('contact-form')" class="btn-primary">
    ➕ Add Contact
  </button>
  @endcan
</div>

@can('clients.edit')
<!-- Add Contact Form -->
<form id="contact-form" class="hidden mt-4 bg-white rounded-xl shadow p-6 space-y-4"
      method="POST" action="{{ route('clients.contacts.store', $client) }}">
  @csrf
  <input type="hidden" name="branch_id" value="{{ $branch->id }}">
  <div class="grid gap-4 md:grid-cols-4">
    <input name="name" type="text" placeholder="Name" class="input" required />
    <input name="email" type="email" placeholder="Email" class="input" />
    <input name="phone" type="text" placeholder="Phone" class="input" />
    <input name="location" type="text" placeholder="Location" class="input" />
  </div>
  <div class="text-right pt-2">
    <button type="submit" class="btn-success">💾 Save Contact</button>
  </div>
</form>
@endcan

<!-- Contacts Table -->
<div class="overflow-x-auto mt-6 bg-white rounded-xl shadow">
  <table class="min-w-full table-auto text-sm text-left">
    <thead class="bg-gray-100 text-gray-600 uppercase text-xs">
      <tr>
        <th class="px-6 py-3">Name</th>
        <th class="px-6 py-3">Email</th>
        <th class="px-6 py-3">Phone</th>
        <th class="px-6 py-3">Location</th>
        <th class="px-6 py-3 text-center">Actions</th>
      </tr>
    </thead>
    <tbody class="divide-y">
      @foreach($branch->contacts as $contact)
        <tr class="hover:bg-gray-50">
          <td class="px-6 py-4 font-medium text-gray-800">{{ $contact->name }}</td>
          <td class="px-6 py-4 text-indigo-600">
            <a href="mailto:{{ $contact->email }}" class="hover:underline">{{ $contact->email }}</a>
          </td>
          <td class="px-6 py-4">{{ $contact->phone }}</td>
          <td class="px-6 py-4 text-gray-500 italic">{{ $contact->location }}</td>
          <td class="px-6 py-4 text-center space-x-2">
            @can('clients.edit')
            <button onclick="toggle('contact-{{ $contact->id }}')" class="btn-blue text-xs">✏️ Edit</button>
            @endcan
            <a href="mailto:{{ $contact->email }}" class="btn-success text-xs">📧 Email</a>
            <button onclick="shareContact('{{ $contact->name }}','{{ $contact->email }}','{{ $contact->phone }}','{{ $contact->location }}')" class="btn-secondary text-xs">🔗 Share</button>
            @can('clients.edit')
            <form method="POST" action="{{ route('contacts.destroy', $contact) }}" class="inline">
              @csrf @method('DELETE')
              <button type="submit" onclick="return confirm('Delete this contact?')" class="btn-danger text-xs">🗑️ Delete</button>
            </form>
            @endcan
          </td>
        </tr>

        @can('clients.edit')
        <!-- Inline Edit Row -->
        <tr id="contact-{{ $contact->id }}" class="hidden bg-gray-50">
          <td colspan="5" class="px-6 py-4">
            <form method="POST" action="{{ route('contacts.update', $contact) }}" class="grid gap-4 md:grid-cols-4">
              @csrf @method('PUT')
              <input name="name" value="{{ $contact->name }}" class="input" required />
              <input name="email" value="{{ $contact->email }}" class="input" />
              <input name="phone" value="{{ $contact->phone }}" class="input" />
              <input name="location" value="{{ $contact->location }}" class="input" />
              <div class="md:col-span-4 text-right pt-2">
                <button type="submit" class="btn-primary">Update</button>
              </div>
            </form>
          </td>
        </tr>
        @endcan
      @endforeach
    </tbody>
  </table>
</div>

<script>
  function shareContact(name, email, phone, location) {
    const text = `👤 Contact Info\nName: ${name}\nEmail: ${email}\nPhone: ${phone}\nLocation: ${location}`;
    if (navigator.share) {
      navigator.share({ title: 'Contact Info', text }).catch(console.error);
    } else {
      prompt('Copy and share:', text);
    }
  }
</script>
<style>
  .input {
    @apply w-full px-3 py-2 border border-gray-300 rounded focus:ring-2 focus:ring-indigo-500;
  }
  .btn-primary {
    @apply bg-indigo-600 text-white px-4 py-2 rounded hover:bg-indigo-700 font-medium;
  }
  .btn-blue {
    @apply bg-blue-500 text-white px-3 py-1 rounded hover:bg-blue-600;
  }
  .btn-success {
    @apply bg-green-600 text-white px-3 py-1 rounded hover:bg-green-700;
  }
  .btn-secondary {
    @apply bg-purple-500 text-white px-3 py-1 rounded hover:bg-purple-600;
  }
  .btn-danger {
    @apply bg-red-600 text-white px-3 py-1 rounded hover:bg-red-700;
  }
</style>
