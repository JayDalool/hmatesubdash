<form method="POST"
    action="{{ $entity->db_host
        ? route('clients.db.update', ['client' => $entity->id])
        : route('clients.db.store', ['client' => $entity->id]) }}">

    @csrf

    @if($entity->db_host)
        @method('PUT')
    @endif

    <h2 class="text-xl font-semibold text-gray-700">Database Credentials</h2>

    <div>
        <label class="block text-sm font-medium text-gray-700">DB Host</label>
        <input type="text" name="db_host" value="{{ old('db_host', $entity->db_host) }}" class="input w-full" placeholder="e.g. 127.0.0.1">
    </div>

    <div>
        <label class="block text-sm font-medium text-gray-700">DB Port</label>
        <input type="text" name="db_port" value="{{ old('db_port', $entity->db_port) }}" class="input w-full" placeholder="e.g. 3306">
    </div>

    <div>
        <label class="block text-sm font-medium text-gray-700">DB Name</label>
        <input type="text" name="db_name" value="{{ old('db_name', $entity->db_name) }}" class="input w-full">
    </div>

    <div>
        <label class="block text-sm font-medium text-gray-700">DB Username</label>
        <input type="text" name="db_username" value="{{ old('db_username', $entity->db_username) }}" class="input w-full">
    </div>

    <div>
        <label class="block text-sm font-medium text-gray-700">DB Password</label>
        <input type="password" name="db_password" value="{{ old('db_password', $entity->db_password) }}" class="input w-full" autocomplete="off">
    </div>

    <div>
        <label class="block text-sm font-medium text-gray-700">Connection URL</label>
        <input type="url" name="link" value="{{ old('link', $entity->link) }}" class="input w-full" placeholder="https://example.com">
    </div>

    <div>
        <label class="block text-sm font-medium text-gray-700">Subscription Start Date</label>
        <input type="date" name="subscription_start_date" value="{{ old('subscription_start_date', optional($entity->subscription_start_date)->format('Y-m-d')) }}" class="input w-full">
    </div>

    <div>
        <label class="block text-sm font-medium text-gray-700">Subscription End Date</label>
        <input type="date" name="subscription_end_date" value="{{ old('subscription_end_date', optional($entity->subscription_end_date)->format('Y-m-d')) }}" class="input w-full">
    </div>

    <div class="flex justify-end">
        <button type="submit" class="btn-primary">💾 Save DB Info</button>
    </div>
</form>
