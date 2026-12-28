<x-app-layout>
    <div class="flex min-h-screen bg-slate-50">
        @include('layouts.sidebar')

        <div class="flex-1 min-w-0 p-6 lg:p-8">
            <div class="w-full space-y-6">
                <section class="rounded-3xl bg-gradient-to-r from-indigo-600 via-blue-600 to-cyan-500 text-white shadow-xl px-6 py-7">
                    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
                        <div>
                            <p class="text-sm text-blue-100 mb-2">Client Management</p>
                            <h1 class="text-3xl font-bold tracking-tight">Add Client</h1>
                            <p class="mt-2 text-sm text-blue-100">Register a new client in the subscription portal.</p>
                        </div>
                    </div>
                </section>

                @if(session('success'))
                    <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">
                        {{ session('success') }}
                    </div>
                @endif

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
                    <form method="POST" action="{{ route('clients.store') }}" class="space-y-6">
                        @csrf

                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <div>
                                <label for="name" class="form-label">Name</label>
                                <input type="text" name="name" id="name" value="{{ old('name') }}" class="input" required placeholder="Client name">
                                @error('name')
                                    <p class="mt-1 text-sm text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="location" class="form-label">Location</label>
                                <input type="text" name="location" id="location" value="{{ old('location') }}" class="input" required placeholder="City or region">
                                @error('location')
                                    <p class="mt-1 text-sm text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div class="flex justify-end gap-3 pt-2">
                            <a href="{{ route('clients.index') }}" class="btn-secondary">Cancel</a>
                            <button type="submit" class="btn-primary">Save Client</button>
                        </div>
                    </form>
                </section>
            </div>
        </div>
    </div>
</x-app-layout>
