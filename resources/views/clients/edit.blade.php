<x-app-layout>
    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        {{-- A refused delete comes back here with the reason; the form shows its own errors. --}}
        <x-flash :with-errors="false" />

        <div>
            <nav aria-label="Breadcrumb" class="mb-1.5 text-[13px] text-gray-600">
                <a href="{{ route('clients.index') }}" class="hover:underline">Clients</a> /
                <a href="{{ route('clients.show', $client) }}" class="hover:underline">{{ $client->name }}</a> /
                <span aria-current="page">Edit</span>
            </nav>
            <h1 class="text-[22px] font-semibold tracking-tight">Edit client</h1>
            <p class="mt-0.5 text-[13px] text-gray-600">Correct the client's name or location. Branches, contacts and licenses are changed on the client's page.</p>
        </div>

        <div class="max-w-[760px] space-y-4">
            <x-form.errors subject="client" :fields="['name' => 'Name', 'location' => 'Location']" />

            <form method="POST" action="{{ route('clients.update', $client) }}" class="rounded-[10px] border border-black/[.08] bg-white">
                @csrf
                @method('PUT')

                <x-form.section title="Client details" description="How the client is listed across HUB.">
                    <x-form.field name="name" label="Name">
                        <x-form.input type="text" :value="old('name', $client->name)" required placeholder="Client name" />
                    </x-form.field>

                    <x-form.field name="location" label="Location" optional>
                        <x-form.input type="text" :value="old('location', $client->location)" placeholder="City or region" />
                    </x-form.field>
                </x-form.section>

                <x-form.footer :cancel="route('clients.show', $client)" submit="Save changes" />
            </form>

            {{-- ClientController::destroy refuses a client with money, ticket or live-access records and
                 comes back here with the reason. --}}
            @can('clients.delete')
                <section class="rounded-[10px] border border-black/[.08] bg-white px-4 py-4 text-sm text-gray-900 sm:px-5" aria-labelledby="delete-client-heading">
                    <h2 id="delete-client-heading" class="text-sm font-semibold">Delete client</h2>
                    <p class="mt-0.5 text-[13px] text-gray-600">
                        Deletes {{ $client->name }} with its branches, contacts, notes, licenses, attachments, installations, stored credentials and backup records.
                        A client with quotations, contracts, payments, tickets or live-access requests cannot be deleted; those records are kept.
                    </p>
                    <form method="POST" action="{{ route('clients.destroy', $client) }}" class="mt-3"
                          onsubmit="return confirm('Delete this client? Its branches, contacts, notes, licenses, attachments, installations, stored credentials and backup records are deleted with it. This cannot be undone.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn-danger btn-sm">Delete client</button>
                    </form>
                </section>
            @endcan
        </div>
    </div>
</x-app-layout>
