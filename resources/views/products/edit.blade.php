{{-- Edit product, with the delete below it. --}}
<x-app-layout>
    @php
        $fields = ['name' => 'Name', 'code' => 'Code', 'description' => 'Description', 'is_active' => 'Active'];
        // After a refused save, as it was sent: an unticked box sends nothing.
        $active = session()->hasOldInput() ? (bool) old('is_active') : (bool) $product->is_active;
    @endphp
    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        <x-flash :with-errors="false" />

        <div>
            <nav aria-label="Breadcrumb" class="mb-1.5 text-[13px] text-gray-600">
                <a href="{{ route('products.index') }}" class="hover:underline">Products</a> / <span aria-current="page">{{ $product->name }}</span>
            </nav>
            <h1 class="text-[22px] font-semibold tracking-tight">Edit {{ $product->name }}</h1>
        </div>

        <div class="max-w-[760px] space-y-4">
            <x-form.errors subject="product" :fields="$fields" />

            <form method="POST" action="{{ route('products.update', $product) }}" class="rounded-[10px] border border-black/[.08] bg-white">
                @csrf
                @method('PUT')

                <x-form.section title="Product">
                    <x-form.field name="name" label="Name">
                        <x-form.input type="text" :value="old('name', $product->name)" required />
                    </x-form.field>

                    <x-form.field name="code" label="Code">
                        <x-form.input type="text" :value="old('code', $product->code)" required />
                    </x-form.field>

                    <x-form.field name="description" label="Description" optional full>
                        <x-form.textarea rows="5" :value="old('description', $product->description)" />
                    </x-form.field>
                </x-form.section>

                <x-form.section title="Status">
                    @include('products.partials.active', ['active' => $active])
                </x-form.section>

                <x-form.footer :cancel="route('products.index')" submit="Save changes" />
            </form>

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
</x-app-layout>
