<x-app-layout>
    <div class="flex min-h-screen bg-slate-50">

        <div class="flex-1 min-w-0 p-6 lg:p-8">
            <div class="w-full space-y-6">
                <section>
                    <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-slate-500">Product Management</p>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Edit Product</h1>
                    <p class="mt-1 text-sm text-slate-500">Update product details safely.</p>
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

                {{-- Moved here from the products list. ProductController::destroy refuses a product that
                     licenses or quotations use and says so on the products list. --}}
                @can('products.manage')
                    <section class="rounded-[10px] border border-black/[.08] bg-white px-4 py-4 text-sm text-gray-900 sm:px-5" aria-labelledby="delete-product-heading">
                        <h2 id="delete-product-heading" class="text-sm font-semibold">Delete product</h2>
                        <p class="mt-0.5 text-[13px] text-gray-600">
                            A product used by licenses or quotations cannot be deleted; mark it inactive instead.
                        </p>
                        <form method="POST" action="{{ route('products.destroy', $product) }}" class="mt-3" onsubmit="return confirm('Delete this product?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn-danger btn-sm">Delete product</button>
                        </form>
                    </section>
                @endcan
            </div>
        </div>
    </div>
</x-app-layout>
