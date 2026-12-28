<x-app-layout>
    <div class="flex min-h-screen bg-slate-50">
        @include('layouts.sidebar')

        <div class="flex-1 min-w-0 p-6 lg:p-8">
            <div class="w-full space-y-6">
                <section class="rounded-3xl bg-gradient-to-r from-indigo-600 via-blue-600 to-cyan-500 text-white shadow-xl px-6 py-7">
                    <p class="text-sm text-blue-100 mb-2">License Management</p>
                    <h1 class="text-3xl font-bold tracking-tight">Add License</h1>
                    <p class="mt-2 text-sm text-blue-100">
                        Assign a product subscription to a client.
                    </p>
                </section>

                <section class="form-card w-full">
                    <form method="POST" action="{{ route('licenses.store') }}" class="space-y-8">
                        @csrf

                        <div class="grid grid-cols-1 xl:grid-cols-12 gap-6">
                            <div class="xl:col-span-4">
                                <label class="form-label">Client</label>
                                <select name="client_id" class="input" required>
                                    <option value="">Select client</option>
                                    @foreach($clients as $client)
                                        <option value="{{ $client->id }}" {{ old('client_id') == $client->id ? 'selected' : '' }}>
                                            {{ $client->name }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('client_id') <p class="mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
                            </div>

                            <div class="xl:col-span-4">
                                <label class="form-label">Product</label>
                                <select name="product_id" class="input" required>
                                    <option value="">Select product</option>
                                    @foreach($products as $product)
                                        <option value="{{ $product->id }}" {{ old('product_id') == $product->id ? 'selected' : '' }}>
                                            {{ $product->name }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('product_id') <p class="mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
                            </div>

                            @include('licenses.partials.branch-and-plan')

                            <div class="xl:col-span-4">
                                <label class="form-label">License Key</label>
                                <input type="text" name="license_key" value="{{ old('license_key') }}" class="input" placeholder="Optional">
                                @error('license_key') <p class="mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
                            </div>

                            <div class="xl:col-span-3">
                                <label class="form-label">Start Date</label>
                                <input type="date" name="start_date" value="{{ old('start_date') }}" class="input">
                                @error('start_date') <p class="mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
                            </div>

                            <div class="xl:col-span-3">
                                <label class="form-label">End Date</label>
                                <input type="date" name="end_date" value="{{ old('end_date') }}" class="input">
                                @error('end_date') <p class="mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
                            </div>

                            <div class="xl:col-span-3">
                                <label class="form-label">Price</label>
                                <input type="number" step="0.01" name="price" value="{{ old('price') }}" class="input" placeholder="0.00">
                                @error('price') <p class="mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
                            </div>

                            <div class="xl:col-span-12">
                                <label class="form-label">Notes</label>
                                <textarea name="notes" rows="6" class="textarea-modern" placeholder="Optional notes...">{{ old('notes') }}</textarea>
                                @error('notes') <p class="mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        <div class="flex flex-wrap justify-end gap-3 pt-2">
                            <a href="{{ route('licenses.index') }}" class="btn-secondary">Cancel</a>
                            <button type="submit" class="btn-primary">Save License</button>
                        </div>
                    </form>
                </section>
            </div>
        </div>
    </div>
</x-app-layout>
