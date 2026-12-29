<x-app-layout>
    @php
        $canDatabase = auth()->user()->can('credentials.edit');
        $fields = ['name' => 'Name', 'location' => 'Location'] + ($canDatabase ? ['db_name' => 'Database name', 'db_host' => 'Database host'] : []);
    @endphp
    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        <x-flash :with-errors="false" />

        <div>
            <nav aria-label="Breadcrumb" class="mb-1.5 text-[13px] text-gray-600">
                <a href="{{ route('clients.index') }}" class="hover:underline">Clients</a> /
                <a href="{{ route('clients.show', $client) }}" class="hover:underline">{{ $client->name }}</a> /
                <a href="{{ route('branches.index', $client) }}" class="hover:underline">Branches</a> /
                <span aria-current="page">Add branch</span>
            </nav>
            <h1 class="text-[22px] font-semibold tracking-tight">Add branch</h1>
            <p class="mt-0.5 text-[13px] text-gray-600">A new branch of {{ $client->name }}. Set the branch's plan, price and dates on its Subscription tab after saving.</p>
        </div>

        <div class="max-w-[760px] space-y-4">
            <x-form.errors subject="branch" :fields="$fields" />

            <form method="POST" action="{{ route('branches.store', $client) }}" class="rounded-[10px] border border-black/[.08] bg-white">
                @csrf

                <x-form.section title="Branch details">
                    <x-form.field name="name" label="Name">
                        <x-form.input type="text" :value="old('name')" required placeholder="Branch name" />
                    </x-form.field>

                    <x-form.field name="location" label="Location" optional>
                        <x-form.input type="text" :value="old('location')" placeholder="Area or address" />
                    </x-form.field>
                </x-form.section>

                {{-- Only for users who may change database details; the controller drops these fields for anyone else. --}}
                @if($canDatabase)
                    <x-form.section title="Database" description="Where the branch's database is. The other connection details are on the branch's DB Info tab.">
                        <x-form.field name="db_name" label="Database name">
                            <x-form.input type="text" :value="old('db_name')" required />
                        </x-form.field>

                        <x-form.field name="db_host" label="Database host">
                            <x-form.input type="text" :value="old('db_host')" required />
                        </x-form.field>
                    </x-form.section>
                @endif

                <x-form.footer :cancel="route('branches.index', $client)" submit="Save branch" />
            </form>
        </div>
    </div>
</x-app-layout>
