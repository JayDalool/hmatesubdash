<x-app-layout>
    <div class="flex min-h-screen bg-slate-50">
        @include('layouts.sidebar')

        <div class="flex-1 min-w-0 p-6 lg:p-8">
            <div class="w-full space-y-6">
                <section class="rounded-3xl bg-gradient-to-r from-indigo-600 via-blue-600 to-cyan-500 text-white shadow-xl px-6 py-7">
                    <p class="text-sm text-blue-100 mb-2">Product Management</p>
                    <h1 class="text-3xl font-bold tracking-tight">Edit Product</h1>
                    <p class="mt-2 text-sm text-blue-100">Update product details safely.</p>
                </section>

                <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 lg:p-8">
                    <form method="POST" action="{{ route('products.update', $product) }}" class="space-y-6">
                        @csrf
                        @method('PUT')

                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Name</label>
                                <input type="text" name="name" value="{{ old('name', $product->name) }}" class="input" required>
                                @error('name')
                                    <p class="mt-1 text-sm text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Code</label>
                                <input type="text" name="code" value="{{ old('code', $product->code) }}" class="input" required>
                                @error('code')
                                    <p class="mt-1 text-sm text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1">Description</label>
                            <textarea name="description" rows="6" class="textarea-modern">{{ old('description', $product->description) }}</textarea>
                            @error('description')
                                <p class="mt-1 text-sm text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $product->is_active) ? 'checked' : '' }}>
                            Active
                        </label>

                        <div class="flex justify-end gap-2 pt-2">
                            <a href="{{ route('products.index') }}" class="btn-secondary">Cancel</a>
                            <button type="submit" class="btn-primary">Update Product</button>
                        </div>
                    </form>
                </section>
            </div>
        </div>
    </div>
</x-app-layout>
