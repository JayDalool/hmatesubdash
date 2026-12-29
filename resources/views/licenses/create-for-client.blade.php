<x-app-layout>
    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        <x-flash :with-errors="false" />

        <div>
            <nav aria-label="Breadcrumb" class="mb-1.5 text-[13px] text-gray-600">
                <a href="{{ route('clients.index') }}" class="hover:underline">Clients</a> /
                <a href="{{ route('clients.show', [$client, 'tab' => 'licenses']) }}" class="hover:underline">{{ $client->name }}</a> /
                <span aria-current="page">Add license</span>
            </nav>
            <h1 class="text-[22px] font-semibold tracking-tight">Add license</h1>
            <p class="mt-0.5 text-[13px] text-gray-600">Start a subscription for {{ $client->name }}. Renewals and plan changes happen on the license page afterwards.</p>
        </div>

        <div class="max-w-[760px] space-y-4">
            @include('licenses.partials.form', [
                'action' => route('licenses.store'),
                'cancel' => route('clients.show', [$client, 'tab' => 'licenses']),
                'submit' => 'Save license',
            ])
        </div>
    </div>
</x-app-layout>
