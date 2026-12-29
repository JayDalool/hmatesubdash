<x-app-layout>
    <div class="flex min-h-screen bg-slate-50">

        <div class="flex-1 min-w-0 p-6 lg:p-8">
            <div class="w-full space-y-6">
                <section>
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-slate-500">Client Management</p>
                            <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Edit Client</h1>
                            <p class="mt-1 text-sm text-slate-500">Update client details.</p>
                        </div>
                    </div>
                </section>

                {{-- Field errors, and a refused delete sent back here. --}}
                <x-flash />

                <section class="form-card w-full">
                    <form action="{{ route('clients.update', $client) }}" method="POST" class="space-y-6">
                        @csrf
                        @method('PUT')

                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <div>
                                <label class="form-label">Name</label>
                                <input type="text" name="name" value="{{ old('name', $client->name) }}" class="input" required placeholder="Client name">
                                @error('name')
                                    <p class="mt-1 text-sm text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label class="form-label">Location</label>
                                <input type="text" name="location" value="{{ old('location', $client->location) }}" class="input" placeholder="City or region">
                                @error('location')
                                    <p class="mt-1 text-sm text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div class="flex justify-end gap-3 pt-2">
                            <a href="{{ route('clients.show', $client) }}" class="btn-secondary">Cancel</a>
                            <button type="submit" class="btn-primary">Update Client</button>
                        </div>
                    </form>
                </section>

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
    </div>
</x-app-layout>
