<x-app-layout>
    <div class="flex min-h-screen bg-slate-50">
        @include('layouts.sidebar')

        <div class="flex-1 min-w-0 p-6 lg:p-8 space-y-6">
            <section class="rounded-3xl bg-gradient-to-r from-indigo-600 via-blue-600 to-cyan-500 text-white shadow-xl px-6 py-7">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
                    <div>
                        <p class="text-sm text-blue-100 mb-2">Product Management</p>
                        <h1 class="text-3xl font-bold tracking-tight">Products</h1>
                        <p class="mt-2 text-sm text-blue-100 max-w-2xl">
                            Manage the systems available in the subscription portal.
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        @can('products.manage')
                        <a href="{{ route('products.create') }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">
                            + Add Product
                        </a>
                        @endcan
                    </div>
                </div>
            </section>

            @if(session('success'))
                <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">
                    {{ session('success') }}
                </div>
            @endif
            @if(session('error'))
                <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
                    {{ session('error') }}
                </div>
            @endif

            <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-4">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                    <div>
                        <h2 class="text-lg font-semibold text-slate-900">Product Directory</h2>
                        <p class="text-sm text-slate-500">Search and manage subscription products.</p>
                    </div>

                    <form method="GET" action="{{ route('products.index') }}" class="flex gap-2 w-full lg:w-auto">
                        <input
                            type="text"
                            name="q"
                            value="{{ request('q') }}"
                            placeholder="Search products..."
                            class="w-full lg:w-72 rounded-xl border border-slate-300 px-4 py-2.5 text-sm shadow-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500"
                        />
                        <button type="submit" class="btn-primary btn-sm">Search</button>
                    </form>
                </div>
            </section>

            <section class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                @forelse($products as $product)
                    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 hover:shadow-md transition">
                        <div class="p-5 space-y-3">
                            <div class="flex items-center justify-between gap-3">
                                <div>
                                    <h3 class="font-semibold text-slate-900">{{ $product->name }}</h3>
                                    <p class="text-xs text-slate-500">{{ $product->code }}</p>
                                </div>

                                <span class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $product->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-700' }}">
                                    {{ $product->is_active ? 'Active' : 'Inactive' }}
                                </span>
                            </div>

                            <p class="text-sm text-slate-600">
                                {{ $product->description ?: 'No description provided.' }}
                            </p>
                        </div>

                        <div class="flex justify-end gap-2 p-4 bg-slate-50 rounded-b-2xl border-t border-slate-100">
                            @can('products.manage')
                            <a href="{{ route('products.edit', $product) }}" class="btn-primary btn-sm">Edit</a>

                            <form action="{{ route('products.destroy', $product) }}" method="POST" onsubmit="return confirm('Delete this product?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-danger btn-sm">Delete</button>
                            </form>
                            @endcan
                        </div>
                    </div>
                @empty
                    <div class="col-span-full bg-white rounded-2xl shadow-sm border border-slate-200 p-8 text-center text-slate-500">
                        No products found.
                    </div>
                @endforelse
            </section>
        </div>
    </div>
</x-app-layout>
