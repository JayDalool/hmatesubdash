<x-app-layout>
    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        <x-flash :with-errors="false" />

        <div>
            <nav aria-label="Breadcrumb" class="mb-1.5 text-[13px] text-gray-600">
                <a href="{{ route('clients.index') }}" class="hover:underline">Clients</a> / <span aria-current="page">Add client</span>
            </nav>
            <h1 class="text-[22px] font-semibold tracking-tight">Add client</h1>
            <p class="mt-0.5 text-[13px] text-gray-600">Register a new client. Its branches, contacts and licenses are added on the client's page afterwards.</p>
        </div>

        <div class="max-w-[760px] space-y-4">
            <x-form.errors subject="client" :fields="['name' => 'Name', 'location' => 'Location']" />

            <form method="POST" action="{{ route('clients.store') }}" class="rounded-[10px] border border-black/[.08] bg-white">
                @csrf

                <x-form.section title="Client details" description="How the client is listed across HUB.">
                    <x-form.field name="name" label="Name">
                        <x-form.input type="text" :value="old('name')" required placeholder="Client name" />
                    </x-form.field>

                    <x-form.field name="location" label="Location">
                        <x-form.input type="text" :value="old('location')" required placeholder="City or region" />
                    </x-form.field>
                </x-form.section>

                <x-form.footer :cancel="route('clients.index')" submit="Save client" />
            </form>
        </div>
    </div>
</x-app-layout>
