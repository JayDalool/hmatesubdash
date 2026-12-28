
<div class="grid grid-cols-1 gap-6 md:grid-cols-2">
    <div>
        <label class="block text-sm font-medium">Name</label>
        <input type="text" name="name" value="{{ old('name', $client->name ?? '') }}" class="w-full border rounded p-2">
    </div>
    @can('credentials.edit')
    <div>
        <label class="block text-sm font-medium">DB Host</label>
        <input type="text" name="db_host" value="{{ old('db_host', $client->db_host ?? '') }}" class="w-full border rounded p-2">
    </div>
    <div>
        <label class="block text-sm font-medium">DB Port</label>
        <input type="text" name="db_port" value="{{ old('db_port', $client->db_port ?? '') }}" class="w-full border rounded p-2">
    </div>
    <div>
        <label class="block text-sm font-medium">DB Name</label>
        <input type="text" name="db_name" value="{{ old('db_name', $client->db_name ?? '') }}" class="w-full border rounded p-2">
    </div>
    <div>
        <label class="block text-sm font-medium">DB Username</label>
        <input type="text" name="db_username" value="{{ old('db_username', $client->db_username ?? '') }}" class="w-full border rounded p-2">
    </div>
    <div>
        <label class="block text-sm font-medium">DB Password</label>
        <input type="password" name="db_password" class="w-full border rounded p-2" autocomplete="new-password">
    </div>
    @endcan
    <div>
        <label class="block text-sm font-medium">Subscription Start Date</label>
        <input type="date" name="subscription_start_date" value="{{ old('subscription_start_date', optional($client->subscription_start_date ?? null)->format('Y-m-d')) }}" class="w-full border rounded p-2">
    </div>
    <div>
        <label class="block text-sm font-medium">Subscription End Date</label>
        <input type="date" name="subscription_end_date" value="{{ old('subscription_end_date', optional($client->subscription_end_date ?? null)->format('Y-m-d')) }}" class="w-full border rounded p-2">
    </div>
    <div>
        <label class="block text-sm font-medium">Renewal Date</label>
        <input type="date" name="renewal_date" value="{{ old('renewal_date', optional($client->renewal_date ?? null)->format('Y-m-d')) }}" class="w-full border rounded p-2">
    </div>
    <div>
        <label class="block text-sm font-medium">Price per Month</label>
        <input type="number" step="0.01" name="price_per_month" value="{{ old('price_per_month', $client->price_per_month ?? '') }}" class="w-full border rounded p-2">
    </div>
</div>
