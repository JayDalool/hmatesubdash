<form method="POST"
    action="{{ $entity->db_host
        ? route('clients.db.update', ['client' => $entity->id])
        : route('clients.db.store', ['client' => $entity->id]) }}">

    @csrf

    @if($entity->db_host)
        @method('PUT')
    @endif

    <div class="space-y-4">
        <div>
            <label class="form-label">DB Host</label>
            <input type="text" name="db_host" value="{{ old('db_host', $entity->db_host) }}" class="input" placeholder="e.g. 127.0.0.1">
        </div>

        <div>
            <label class="form-label">DB Port</label>
            <input type="text" name="db_port" value="{{ old('db_port', $entity->db_port) }}" class="input" placeholder="e.g. 3306">
        </div>

        <div>
            <label class="form-label">DB Name</label>
            <input type="text" name="db_name" value="{{ old('db_name', $entity->db_name) }}" class="input">
        </div>

        <div>
            <label class="form-label">DB Username</label>
            <input type="text" name="db_username" value="{{ old('db_username', $entity->db_username) }}" class="input">
        </div>

        <div>
            <label class="form-label">DB Password</label>
            <input type="password" name="db_password" class="input" autocomplete="new-password">
            <p class="mt-1 text-xs text-slate-500">Leave blank to keep the current password.</p>
        </div>

        <div>
            <label class="form-label">Connection URL</label>
            <input type="url" name="link" value="{{ old('link', $entity->link) }}" class="input" placeholder="https://example.com">
        </div>

        <div>
            <label class="form-label">Subscription Start Date</label>
            <input type="date" name="subscription_start_date" value="{{ old('subscription_start_date', optional($entity->subscription_start_date)->format('Y-m-d')) }}" class="input">
        </div>

        <div>
            <label class="form-label">Subscription End Date</label>
            <input type="date" name="subscription_end_date" value="{{ old('subscription_end_date', optional($entity->subscription_end_date)->format('Y-m-d')) }}" class="input">
        </div>

        <div class="flex justify-end pt-2">
            <button type="submit" class="btn-primary">💾 Save DB Info</button>
        </div>
    </div>
</form>
