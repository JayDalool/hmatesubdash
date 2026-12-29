{{-- Products. Rows from ProductController::index; every user with clients.view sees the list, only
     products.manage adds and opens a product (its edit page, which also deletes it). --}}
@use('App\Support\ListPage')
<x-app-layout>
    @php
        $canManage = auth()->user()->can('products.manage');
        $sub = 'mt-px block text-xs font-normal text-gray-600';
        $notes = ['name' => ['asc' => 'Sorted by name', 'desc' => 'Sorted by name, Z to A']];
        $total = $views['all'][1];
        $filtered = $search !== '' || $view !== 'all';
    @endphp

    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        {{-- The result of a save or delete, and a refused delete sent back here. --}}
        <x-flash />

        <x-list.header title="Products" :count="$total . ' ' . Str::plural('product', $total) . ' · ' . $views['active'][1] . ' active'">
            @if($canManage)
                <x-slot:actions>
                    <a href="{{ route('products.create') }}" class="btn-primary">@include('dashboard.icon', ['name' => 'plus', 'class' => 'h-4 w-4'])Add product</a>
                </x-slot:actions>
            @endif
        </x-list.header>

        <div class="space-y-3">
            <x-list.views :views="$views" :current="$view" label="Products by status" />

            <x-list.filters :search="$search" placeholder="Name, code or description…" label="Search products"
                            :clear="$search !== '' ? ListPage::url(['q' => null]) : null" :note="$notes[$sorting['column']][$sorting['dir']]" />

            <x-list.table :rows="$products" caption="Products">
                <x-slot:head>
                    <x-list.sort column="name" label="Product" :sorting="$sorting" />
                    <th scope="col">Description</th>
                    <th scope="col">Status</th>
                </x-slot:head>

                @forelse($products as $product)
                    <tr>
                        <td data-cell="main">
                            {{-- Without products.manage there is no product page to open. --}}
                            @if($canManage)
                                <a href="{{ route('products.edit', $product) }}" class="rounded-sm font-medium text-gray-900 hover:text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">{{ $product->name }}</a>
                            @else
                                <span class="font-medium">{{ $product->name }}</span>
                            @endif
                            <span class="{{ $sub }}">{{ $product->code }}</span>
                        </td>
                        <td @class(['w-full min-w-[260px] !whitespace-normal max-sm:min-w-0 max-sm:basis-full', 'max-sm:!hidden' => ! $product->description])>
                            @if($product->description)
                                <span class="line-clamp-2">{{ $product->description }}</span>
                            @else
                                <span class="text-gray-400">No description</span>
                            @endif
                        </td>
                        <td data-cell="status"><x-list.badge :tone="$product->is_active ? 'good' : 'off'" :text="$product->is_active ? 'Active' : 'Inactive'" /></td>
                    </tr>
                @empty
                    <x-list.empty colspan="3" :clear="$filtered ? ListPage::url(['q' => null, 'view' => null]) : null">
                        @if(! $filtered)
                            No products yet.
                        @elseif($search !== '')
                            No products match “{{ $search }}”{{ $view !== 'all' ? ' in this view' : '' }}.
                        @else
                            No products match this view.
                        @endif
                    </x-list.empty>
                @endforelse
            </x-list.table>
        </div>
    </div>
</x-app-layout>
