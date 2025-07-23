<!-- Section Header -->
<div class="flex justify-between items-center mb-4">
  <div>
    <h2 class="text-2xl font-semibold text-gray-800">Contacts</h2>
    <p class="text-gray-500 text-sm">People associated with this client.</p>
  </div>
  <button onclick="toggle('contact-form')" class="btn-primary">
    <i class="ph-plus-bold mr-2"></i> Add Contact
  </button>
</div>

<!-- Add Contact Form -->
<form id="contact-form" class="hidden mt-4 bg-white rounded-xl shadow p-6 space-y-4" method="POST" action="{{ route('clients.contacts.store', $client) }}">
  @csrf
  <div class="grid gap-4 md:grid-cols-4">
    <input name="name" type="text" placeholder="Name" class="input" required />
    <input name="email" type="email" placeholder="Email" class="input" />
    <input name="phone" type="text" placeholder="Phone" class="input" />
    <input name="location" type="text" placeholder="Location" class="input" />
  </div>
  <div class="text-right pt-2">
    <button type="submit" class="btn-primary">Save</button>
  </div>
</form>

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
      @foreach($client->contacts as $contact)
      <tr class="hover:bg-gray-50">
        <td class="px-6 py-4 font-medium text-gray-800">{{ $contact->name }}</td>
        <td class="px-6 py-4 text-indigo-600">
          <a href="mailto:{{ $contact->email }}" class="hover:underline">{{ $contact->email }}</a>
        </td>
        <td class="px-6 py-4">{{ $contact->phone }}</td>
        <td class="px-6 py-4 text-gray-500 italic">{{ $contact->location }}</td>
        <td class="px-6 py-4 text-center space-x-2">
          <button onclick="toggle('contact-{{ $contact->id }}')" class="btn-filled">✏️ Edit</button>
          <a href="mailto:{{ $contact->email }}" class="btn-filled bg-green-600 hover:bg-green-700">📧 Email</a>
          <button onclick="shareContact('{{ $contact->name }}','{{ $contact->email }}','{{ $contact->phone }}','{{ $contact->location }}')" class="btn-filled bg-blue-600 hover:bg-blue-700">🔗 Share</button>
          <form method="POST" action="{{ route('contacts.destroy', $contact) }}" class="inline">
            @csrf @method('DELETE')
            <button type="submit" onclick="return confirm('Delete this contact?')" class="btn-filled bg-red-600 hover:bg-red-700">🗑️ Delete</button>
          </form>
        </td>
      </tr>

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
  padding: 0.75rem;
  border: 1px solid #e5e7eb;
  border-radius: 0.5rem;
  width: 100%;
}
.input:focus {
  outline: none;
  border-color: #6366f1;
  box-shadow: 0 0 0 1px #6366f1;
}
.btn-primary {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 0.45rem 1rem;
  background-color: #6366f1;
  color: white;
  border-radius: 0.5rem;
  font-weight: 500;
  transition: background-color 0.2s;
}
.btn-primary:hover {
  background-color: #4f46e5;
}
.btn-filled {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  padding: 0.4rem 0.7rem;
  font-size: 0.85rem;
  font-weight: 500;
  color: white;
  background-color: #6366f1;
  border-radius: 0.5rem;
  transition: background-color 0.2s ease-in-out, transform 0.1s ease;
}
.btn-filled:hover {
  transform: translateY(-1px);
}


</style>
