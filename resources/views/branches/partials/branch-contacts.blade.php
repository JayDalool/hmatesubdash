{{-- The branch's contacts (branch page, Contacts tab). Adding, editing and deleting need clients.edit. --}}
@php
    // A refused add, or a refused edit of one contact, opens again with what was typed; the rest stay closed.
    $refusedAdd = old('_form') === 'contact';
    $refusedEdit = $branch->contacts->first(fn ($contact) => old('_form') === "contact-{$contact->id}")?->id;
@endphp
<div class="space-y-3" x-data="{ adding: @js($refusedAdd), editing: @js($refusedEdit) }">
    <div class="flex flex-wrap items-end gap-2">
        <div class="min-w-0">
            <h2 class="text-sm font-semibold">Contacts</h2>
            <p class="mt-0.5 text-[13px] text-gray-600">People associated with this branch.</p>
        </div>
        @can('clients.edit')
            <button type="button" class="btn-primary btn-sm ml-auto" @click="adding = ! adding; adding && $nextTick(() => $refs.contactName.focus())" :aria-expanded="adding.toString()" aria-controls="contact-form">
                @include('dashboard.icon', ['name' => 'plus', 'class' => 'h-3.5 w-3.5'])Add contact
            </button>
        @endcan
    </div>

    @can('clients.edit')
        <form id="contact-form" method="POST" action="{{ route('clients.contacts.store', $client) }}" x-show="adding" @unless($refusedAdd) style="display: none" @endunless
              class="grid grid-cols-1 gap-3 rounded-[10px] border border-black/[.08] bg-white p-3 sm:grid-cols-2 sm:p-4 lg:grid-cols-4">
            @csrf
            <input type="hidden" name="_form" value="contact">
            <input type="hidden" name="branch_id" value="{{ $branch->id }}">
            <div>
                <label for="contact-name" class="{{ $label }}">Name</label>
                <input id="contact-name" x-ref="contactName" name="name" type="text" maxlength="255" value="{{ $oldFor('contact', 'name') }}" class="{{ $input }}" required>
            </div>
            <div>
                <label for="contact-email" class="{{ $label }}">Email</label>
                <input id="contact-email" name="email" type="email" maxlength="255" value="{{ $oldFor('contact', 'email') }}" class="{{ $input }}">
            </div>
            <div>
                <label for="contact-phone" class="{{ $label }}">Phone</label>
                <input id="contact-phone" name="phone" type="text" maxlength="20" value="{{ $oldFor('contact', 'phone') }}" class="{{ $input }}">
            </div>
            <div>
                <label for="contact-location" class="{{ $label }}">Location</label>
                <input id="contact-location" name="location" type="text" maxlength="255" value="{{ $oldFor('contact', 'location') }}" class="{{ $input }}">
            </div>
            <div class="flex gap-2 sm:col-span-2 lg:col-span-4">
                <button type="submit" class="btn-primary btn-sm">Save contact</button>
                <button type="button" class="btn-secondary btn-sm" @click="adding = false">Cancel</button>
            </div>
        </form>
    @endcan

    <x-list.table :caption="'Contacts of ' . $branch->name">
        <x-slot:head>
            <th scope="col">Name</th>
            <th scope="col">Email</th>
            <th scope="col">Phone</th>
            <th scope="col">Location</th>
            <th scope="col"><span class="sr-only">Actions</span></th>
        </x-slot:head>

        @forelse($branch->contacts as $contact)
            <tr>
                <td data-cell="main" class="font-medium max-sm:!basis-full">{{ $contact->name }}</td>
                <td @class(['max-sm:!hidden' => ! $contact->email])>
                    @if($contact->email)
                        <a href="mailto:{{ $contact->email }}" class="rounded-sm hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">{{ $contact->email }}</a>
                    @else
                        <span class="text-gray-400">—</span>
                    @endif
                </td>
                <td @class(['max-sm:!hidden' => ! $contact->phone])>{{ $contact->phone ?: '—' }}</td>
                <td @class(['max-sm:!hidden' => ! $contact->location])>{{ $contact->location ?: '—' }}</td>
                <td class="text-right max-sm:basis-full">
                    <span class="inline-flex flex-wrap items-center gap-x-2.5 gap-y-1">
                        @can('clients.edit')
                            <button type="button" class="{{ $link }}" @click="editing = editing === {{ $contact->id }} ? null : {{ $contact->id }}"
                                    :aria-expanded="(editing === {{ $contact->id }}).toString()" aria-controls="contact-{{ $contact->id }}">Edit<span class="sr-only">: {{ $contact->name }}</span></button>
                        @endcan
                        @if($contact->email)
                            <a href="mailto:{{ $contact->email }}" class="{{ $link }}">Email<span class="sr-only">: {{ $contact->name }}</span></a>
                        @endif
                        <button type="button" class="{{ $link }}" onclick="shareContact(@js(['name' => $contact->name, 'email' => $contact->email ?? '', 'phone' => $contact->phone ?? '', 'location' => $contact->location ?? '']))">Share<span class="sr-only">: {{ $contact->name }}</span></button>
                        @can('clients.edit')
                            <form method="POST" action="{{ route('contacts.destroy', $contact) }}" onsubmit="return confirm('Delete this contact?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="{{ $danger }}">Delete<span class="sr-only">: {{ $contact->name }}</span></button>
                            </form>
                        @endcan
                    </span>
                </td>
            </tr>
            @can('clients.edit')
                @php
                    $editForm = "contact-{$contact->id}";
                    $edited = $refusedEdit === $contact->id;
                    $editValue = fn (string $key) => $edited ? $oldFor($editForm, $key) : $contact->{$key};
                @endphp
                <tr x-show="editing === {{ $contact->id }}" @unless($edited) x-cloak @endunless>
                    <td colspan="5" data-cell="main" class="!whitespace-normal max-sm:!basis-full">
                        <form id="contact-{{ $contact->id }}" method="POST" action="{{ route('contacts.update', $contact) }}" class="grid grid-cols-1 gap-2 py-1 sm:grid-cols-2 lg:grid-cols-4">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="_form" value="{{ $editForm }}">
                            <input name="name" maxlength="255" value="{{ $editValue('name') }}" class="{{ $input }}" required aria-label="Name">
                            <input name="email" type="email" maxlength="255" value="{{ $editValue('email') }}" class="{{ $input }}" aria-label="Email">
                            <input name="phone" maxlength="20" value="{{ $editValue('phone') }}" class="{{ $input }}" aria-label="Phone">
                            <input name="location" maxlength="255" value="{{ $editValue('location') }}" class="{{ $input }}" aria-label="Location">
                            <div class="flex gap-2 sm:col-span-2 lg:col-span-4">
                                <button type="submit" class="btn-primary btn-sm">Update</button>
                                <button type="button" class="btn-secondary btn-sm" @click="editing = null">Cancel</button>
                            </div>
                        </form>
                    </td>
                </tr>
            @endcan
        @empty
            <x-list.empty colspan="5">No contacts for this branch yet.</x-list.empty>
        @endforelse
    </x-list.table>
</div>

<script>
    function shareContact(contact) {
        const text = `👤 Contact Info\nName: ${contact.name}\nEmail: ${contact.email}\nPhone: ${contact.phone}\nLocation: ${contact.location}`;
        if (navigator.share) {
            navigator.share({ title: 'Contact Info', text }).catch(console.error);
        } else {
            prompt('Copy and share:', text);
        }
    }
</script>
