@php
    // A tampered request can post a list (db_host[]=x); old() gives it back, which is no text to show.
    $oldStr = fn (string $key, $default = null) => is_scalar($v = old($key, $default)) ? (string) $v : '';
@endphp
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
            <input type="text" name="db_host" value="{{ $oldStr('db_host', $entity->db_host) }}" class="input" placeholder="e.g. 127.0.0.1">
        </div>

        <div>
            <label class="form-label">DB Port</label>
            <input type="text" name="db_port" value="{{ $oldStr('db_port', $entity->db_port) }}" class="input" placeholder="e.g. 3306">
        </div>

        <div>
            <label class="form-label">DB Name</label>
            <input type="text" name="db_name" value="{{ $oldStr('db_name', $entity->db_name) }}" class="input">
        </div>

        <div>
            <label class="form-label">DB Username</label>
            <input type="text" name="db_username" value="{{ $oldStr('db_username', $entity->db_username) }}" class="input">
        </div>

        <div>
            <label class="form-label">DB Password</label>
            <input type="password" name="db_password" class="input" autocomplete="new-password">
            <p class="mt-1 text-xs text-slate-500">Leave blank to keep the current password.</p>
        </div>

        <div>
            <label class="form-label">Connection URL</label>
            <input type="url" name="link" value="{{ $oldStr('link', $entity->link) }}" class="input" placeholder="https://example.com">
        </div>

        <div class="flex justify-end pt-2">
            <button type="submit" class="btn-primary">💾 Save DB Info</button>
        </div>
    </div>
</form>
