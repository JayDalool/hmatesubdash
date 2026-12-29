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

                @if($errors->any())
                    <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
                        <ul class="list-disc pl-4 space-y-1">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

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
            </div>
        </div>
    </div>
</x-app-layout>
