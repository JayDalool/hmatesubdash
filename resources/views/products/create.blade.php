<x-app-layout>
    <div class="flex min-h-screen bg-slate-50">
        @include('layouts.sidebar')

        <div class="flex-1 min-w-0 p-6 lg:p-8">
            <div class="w-full space-y-6">
                <section class="rounded-3xl bg-gradient-to-r from-indigo-600 via-blue-600 to-cyan-500 text-white shadow-xl px-6 py-7">
                    <p class="text-sm text-blue-100 mb-2">Product Management</p>
                    <h1 class="text-3xl font-bold tracking-tight">Add Product</h1>
                    <p class="mt-2 text-sm text-blue-100">
                        Create a new system like HMATE, HRMATE, or Pharmacy.
                    </p>
                </section>

                <section class="form-card w-full">
                    <form method="POST" action="{{ route('products.store') }}" class="space-y-8">
                        @csrf

                        <div class="grid grid-cols-1 xl:grid-cols-12 gap-6">
                            <div class="xl:col-span-5">
                                <label class="form-label">Name</label>
                                <input
                                    type="text"
                                    name="name"
                                    value="{{ old('name') }}"
                                    class="input"
                                    placeholder="Enter product name"
                                    required
                                >
                                @error('name')
                                    <p class="mt-2 text-sm text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="xl:col-span-4">
                                <label class="form-label">Code</label>
                                <input
                                    type="text"
                                    name="code"
                                    value="{{ old('code') }}"
                                    class="input"
                                    placeholder="Optional, auto-generate"
                                >
                                @error('code')
                                    <p class="mt-2 text-sm text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="xl:col-span-3 flex items-end">
                                <label class="inline-flex items-center gap-3 rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm font-medium text-slate-700 w-full xl:w-auto">
                                    <input type="checkbox" name="is_active" value="1" checked class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                                    Active Product
                                </label>
                            </div>

                            <div class="xl:col-span-12">
                                <label class="form-label">Description</label>
                                <textarea
                                    name="description"
                                    rows="7"
                                    class="textarea-modern"
                                    placeholder="Write a short description for this product..."
                                >{{ old('description') }}</textarea>
                                @error('description')
                                    <p class="mt-2 text-sm text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div class="flex flex-wrap justify-end gap-3 pt-2">
                            <a href="{{ route('products.index') }}" class="btn-secondary">
                                Cancel
                            </a>
                            <button type="submit" class="btn-primary">
                                Save Product
                            </button>
                        </div>
                    </form>
                </section>
            </div>
        </div>
    </div>
</x-app-layout>
