{{-- Contacts and branches. Adding and editing need clients.edit; deleting a branch needs clients.delete. --}}
@php
    // Refilled only for the form that was refused. A tampered list (name[]=x) is no text to show.
    $oldFor = fn (string $form, string $key) => old('_form') === $form && is_scalar($v = old($key)) ? $v : null;
    $wholeClient = $licenses['rows']->whereNull('branch_id')->reject(fn ($s) => in_array($s->status, ['cancelled', 'terminated'], true))->isNotEmpty();
@endphp
<div class="grid grid-cols-1 gap-4">
    <section class="{{ $card }}" aria-labelledby="contacts-heading" x-data="{ adding: @js(old('_form') === 'contact') }">
        <div class="flex flex-wrap items-center gap-2">
            <h2 id="contacts-heading" class="text-sm font-semibold">Contacts</h2>
            @can('clients.edit')
                <button type="button" class="btn-primary btn-sm ml-auto" @click="adding = ! adding; adding && $nextTick(() => $refs.contactName.focus())" :aria-expanded="adding.toString()" aria-controls="contact-form">
                    @include('dashboard.icon', ['name' => 'plus', 'class' => 'h-3.5 w-3.5'])Add contact
                </button>
            @endcan
        </div>

        @can('clients.edit')
            <form id="contact-form" method="POST" action="{{ route('clients.contacts.store', $client) }}" x-show="adding" @if(old('_form') !== 'contact') style="display: none" @endif
                  class="mt-3 grid grid-cols-1 gap-3 rounded-lg border border-black/[.08] bg-gray-50 p-3 sm:grid-cols-2 lg:grid-cols-4">
                @csrf
                <input type="hidden" name="_form" value="contact">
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
                    <input id="contact-phone" name="phone" type="tel" maxlength="20" value="{{ $oldFor('contact', 'phone') }}" class="{{ $input }}">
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

        @if($client->contacts->isEmpty())
            <p class="mt-2 text-[13px] text-gray-600">No contacts yet.</p>
        @else
            {{-- Below sm the table scrolls sideways; the open edit form keeps to the visible width (100cqw of
                 this wrapper) and stays in view when the table is scrolled to its Edit links. --}}
            <div class="{{ $tableWrap }} mt-1.5 max-sm:[container-type:inline-size]">
                <table class="{{ $table }}">
                    <thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Location</th>@can('clients.edit')<th><span class="sr-only">Actions</span></th>@endcan</tr></thead>
                    @foreach($client->contacts as $contact)
                        @php
                            // A refused edit of this contact opens again with what was typed.
                            $editForm = "contact-{$contact->id}";
                            $edited = old('_form') === $editForm;
                            $editValue = fn (string $key) => $edited ? $oldFor($editForm, $key) : $contact->{$key};
                        @endphp
                        <tbody x-data="{ editing: @js($edited) }">
                            <tr>
                                <td class="font-medium">{{ $contact->name }}</td>
                                <td>@if($contact->email)<a href="mailto:{{ $contact->email }}" class="hover:underline">{{ $contact->email }}</a>@else — @endif</td>
                                <td>@if($contact->phone)<a href="tel:{{ $contact->phone }}" class="hover:underline">{{ $contact->phone }}</a>@else — @endif</td>
                                <td>{{ $contact->location ?: '—' }}</td>
                                @can('clients.edit')
                                    <td class="whitespace-nowrap text-right">
                                        <span class="inline-flex items-center gap-2.5">
                                            <button type="button" class="{{ $link }}" @click="editing = ! editing" :aria-expanded="editing.toString()" aria-controls="contact-{{ $contact->id }}">Edit<span class="sr-only">: {{ $contact->name }}</span></button>
                                            <form method="POST" action="{{ route('contacts.destroy', $contact) }}" onsubmit="return confirm('Delete this contact?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="rounded-sm text-[13px] text-[#a32222] hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">Delete<span class="sr-only">: {{ $contact->name }}</span></button>
                                            </form>
                                        </span>
                                    </td>
                                @endcan
                            </tr>
                            @can('clients.edit')
                                <tr x-show="editing" @unless($edited) x-cloak @endunless>
                                    <td colspan="5" class="!whitespace-normal">
                                        <form id="contact-{{ $contact->id }}" method="POST" action="{{ route('contacts.update', $contact) }}" class="grid grid-cols-1 gap-2 py-1 max-sm:sticky max-sm:left-2 max-sm:max-w-[calc(100cqw-1rem)] sm:grid-cols-2 lg:grid-cols-4">
                                            @csrf
                                            @method('PUT')
                                            <input type="hidden" name="_form" value="{{ $editForm }}">
                                            <input name="name" maxlength="255" value="{{ $editValue('name') }}" class="{{ $input }}" required aria-label="Name">
                                            <input name="email" type="email" maxlength="255" value="{{ $editValue('email') }}" class="{{ $input }}" aria-label="Email">
                                            <input name="phone" maxlength="20" value="{{ $editValue('phone') }}" class="{{ $input }}" aria-label="Phone">
                                            <input name="location" maxlength="255" value="{{ $editValue('location') }}" class="{{ $input }}" aria-label="Location">
                                            <div class="flex gap-2 sm:col-span-2 lg:col-span-4">
                                                <button type="submit" class="btn-primary btn-sm">Save</button>
                                                <button type="button" class="btn-secondary btn-sm" @click="editing = false">Cancel</button>
                                            </div>
                                        </form>
                                    </td>
                                </tr>
                            @endcan
                        </tbody>
                    @endforeach
                </table>
            </div>
        @endif
    </section>

    <section class="{{ $card }}" aria-labelledby="branches-heading" x-data="{ adding: @js(old('_form') === 'branch') }">
        <div class="flex flex-wrap items-center gap-2">
            <h2 id="branches-heading" class="text-sm font-semibold">Branches</h2>
            @can('clients.edit')
                <button type="button" class="btn-secondary btn-sm ml-auto" @click="adding = ! adding; adding && $nextTick(() => $refs.branchName.focus())" :aria-expanded="adding.toString()" aria-controls="branch-form">
                    @include('dashboard.icon', ['name' => 'plus', 'class' => 'h-3.5 w-3.5'])Add branch
                </button>
            @endcan
        </div>

        @can('clients.edit')
            <form id="branch-form" method="POST" action="{{ route('branches.store', $client) }}" x-show="adding" @if(old('_form') !== 'branch') style="display: none" @endif
                  class="mt-3 grid grid-cols-1 gap-3 rounded-lg border border-black/[.08] bg-gray-50 p-3 sm:grid-cols-2">
                @csrf
                <input type="hidden" name="_form" value="branch">
                <div>
                    <label for="branch-name" class="{{ $label }}">Branch name</label>
                    <input id="branch-name" x-ref="branchName" name="name" type="text" maxlength="255" value="{{ $oldFor('branch', 'name') }}" class="{{ $input }}" required>
                </div>
                <div>
                    <label for="branch-location" class="{{ $label }}">Location</label>
                    <input id="branch-location" name="location" type="text" maxlength="255" value="{{ $oldFor('branch', 'location') }}" class="{{ $input }}" required>
                </div>
                <div class="flex gap-2 sm:col-span-2">
                    <button type="submit" class="btn-primary btn-sm">Save branch</button>
                    <button type="button" class="btn-secondary btn-sm" @click="adding = false">Cancel</button>
                </div>
            </form>
        @endcan

        @if($client->branches->isEmpty())
            <p class="mt-2 text-[13px] text-gray-600">No branches.</p>
        @else
            <div class="{{ $tableWrap }} mt-1.5">
                <table class="{{ $table }}">
                    <thead><tr><th>Branch</th><th>Location</th><th>Licenses</th>@if($user->can('clients.edit') || $user->can('clients.delete'))<th><span class="sr-only">Actions</span></th>@endif</tr></thead>
                    <tbody>
                        @foreach($client->branches as $branch)
                            @php $branchLicenses = $licenses['rows']->where('branch_id', $branch->id); @endphp
                            <tr>
                                <td><a href="{{ route('branches.show', [$client, $branch]) }}" class="{{ $link }}">{{ $branch->name }}</a></td>
                                <td>{{ $branch->location ?: '—' }}</td>
                                <td>
                                    @forelse($branchLicenses as $license)
                                        @php $licenseStatus = $statuses[$license->calculated_status] ?? [ucfirst($license->calculated_status), 'off']; @endphp
                                        <div class="flex flex-wrap items-center gap-1.5 {{ $loop->first ? '' : 'mt-1' }}">{{ $license->product?->name }}{{ $license->plan ? ' ' . $license->plan->name : '' }} · @include('dashboard.badge', ['tone' => $licenseStatus[1], 'text' => $licenseStatus[0]])</div>
                                    @empty
                                        <span class="text-gray-600">{{ $wholeClient ? 'Covered by the whole-client license' : 'No license' }}</span>
                                    @endforelse
                                </td>
                                @if($user->can('clients.edit') || $user->can('clients.delete'))
                                    <td class="whitespace-nowrap text-right">
                                        <span class="inline-flex items-center gap-2.5">
                                            @can('clients.edit')
                                                <a href="{{ route('branches.edit', [$client, $branch]) }}" class="{{ $link }}">Edit<span class="sr-only">: {{ $branch->name }}</span></a>
                                            @endcan
                                            @can('clients.delete')
                                                <form method="POST" action="{{ route('branches.destroy', [$client, $branch]) }}" onsubmit="return confirm('Delete this branch?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="rounded-sm text-[13px] text-[#a32222] hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">Delete<span class="sr-only">: {{ $branch->name }}</span></button>
                                                </form>
                                            @endcan
                                        </span>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
