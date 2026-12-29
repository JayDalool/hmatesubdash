{{-- Add product. ProductController::store makes the code from the name when it is left empty. --}}
<x-app-layout>
    @php
        $fields = ['name' => 'Name', 'code' => 'Code', 'description' => 'Description', 'is_active' => 'Active'];
        // Ticked for a new product; after a refused save, as it was sent.
        $active = session()->hasOldInput() ? (bool) old('is_active') : true;
    @endphp
    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        <x-flash :with-errors="false" />

        <div>
            <nav aria-label="Breadcrumb" class="mb-1.5 text-[13px] text-gray-600">
                <a href="{{ route('products.index') }}" class="hover:underline">Products</a> / <span aria-current="page">Add product</span>
            </nav>
            <h1 class="text-[22px] font-semibold tracking-tight">Add product</h1>
            <p class="mt-0.5 text-[13px] text-gray-600">A system clients are licensed for, such as HMATE, HRMATE or Pharmacy.</p>
        </div>

        <div class="max-w-[760px] space-y-4">
            <x-form.errors subject="product" :fields="$fields" />

            <form method="POST" action="{{ route('products.store') }}" class="rounded-[10px] border border-black/[.08] bg-white">
                @csrf

                <x-form.section title="Product">
                    <x-form.field name="name" label="Name">
                        <x-form.input type="text" :value="old('name')" placeholder="e.g. H-Mate" required />
                    </x-form.field>

                    <x-form.field name="code" label="Code" optional help="Left empty, it is made from the name.">
                        <x-form.input type="text" :value="old('code')" placeholder="e.g. HMATE" />
                    </x-form.field>

                    <x-form.field name="description" label="Description" optional full>
                        <x-form.textarea rows="5" :value="old('description')" placeholder="What the product does, in a line or two" />
                    </x-form.field>
                </x-form.section>

                <x-form.section title="Status">
                    @include('products.partials.active', ['active' => $active])
                </x-form.section>

                <x-form.footer :cancel="route('products.index')" submit="Save product" />
            </form>
        </div>
    </div>
</x-app-layout>
