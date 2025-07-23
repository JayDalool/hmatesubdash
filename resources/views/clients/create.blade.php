

<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Add Client') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg p-6">
                <form action="{{ route('clients.store') }}" method="POST" class="space-y-6">
                    @csrf

                    <div>
                        <label for="name" class="block font-medium text-sm text-gray-700">Name</label>
                        <input type="text" name="name" id="name" class="mt-1 block w-full rounded border-gray-300 shadow-sm" required>
                    </div>

                    <div>
                        <label for="db_host" class="block font-medium text-sm text-gray-700">Database Host</label>
                        <input type="text" name="db_host" id="db_host" class="mt-1 block w-full rounded border-gray-300 shadow-sm" required>
                    </div>

                    <div>
                        <label for="db_port" class="block font-medium text-sm text-gray-700">Database Port</label>
                        <input type="text" name="db_port" id="db_port" class="mt-1 block w-full rounded border-gray-300 shadow-sm" required>
                    </div>

                    <div>
                        <label for="db_name" class="block font-medium text-sm text-gray-700">Database Name</label>
                        <input type="text" name="db_name" id="db_name" class="mt-1 block w-full rounded border-gray-300 shadow-sm" required>
                    </div>

                    <div>
                        <label for="db_username" class="block font-medium text-sm text-gray-700">Database Username</label>
                        <input type="text" name="db_username" id="db_username" class="mt-1 block w-full rounded border-gray-300 shadow-sm" required>
                    </div>

                    <div>
                        <label for="db_password" class="block font-medium text-sm text-gray-700">Database Password</label>
                        <input type="password" name="db_password" id="db_password" class="mt-1 block w-full rounded border-gray-300 shadow-sm" required>
                    </div>

                    <div>
                        <label for="subscription_start_date" class="block font-medium text-sm text-gray-700">Subscription Start Date</label>
                        <input type="date" name="subscription_start_date" id="subscription_start_date" class="mt-1 block w-full rounded border-gray-300 shadow-sm" required>
                    </div>

                    <div>
                        <label for="subscription_end_date" class="block font-medium text-sm text-gray-700">Subscription End Date</label>
                        <input type="date" name="subscription_end_date" id="subscription_end_date" class="mt-1 block w-full rounded border-gray-300 shadow-sm">
                    </div>

                    <div>
                        <label for="renewal_date" class="block font-medium text-sm text-gray-700">Renewal Date</label>
                        <input type="date" name="renewal_date" id="renewal_date" class="mt-1 block w-full rounded border-gray-300 shadow-sm">
                    </div>

                    <div>
                        <label for="price_per_month" class="block font-medium text-sm text-gray-700">Price per Month</label>
                        <input type="number" name="price_per_month" step="0.01" id="price_per_month" class="mt-1 block w-full rounded border-gray-300 shadow-sm" required>
                    </div>

                    <div>
                        <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">Save Client</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
