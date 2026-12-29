{{-- Database details of a client (client page, Support tab) or a branch (branch page, DB info tab).
     A client's form posts to its own routes by default; a branch passes $dbAction and $dbPut. --}}
@php
    // A tampered request can post a list (db_host[]=x); old() gives it back, which is no text to show.
    $oldStr = fn (string $key, $default = null) => is_scalar($v = old($key, $default)) ? (string) $v : '';
    $dbAction ??= $entity->db_host
        ? route('clients.db.update', ['client' => $entity->id])
        : route('clients.db.store', ['client' => $entity->id]);
    $dbPut ??= (bool) $entity->db_host;
    $dbId = 'db-' . ($entity instanceof \App\Models\Branch ? 'branch' : 'client');
    $dbLabel = 'mb-1 block text-[13px] text-gray-600';
    $dbInput = 'block w-full rounded-lg border-black/[.14] text-sm text-gray-900 placeholder:text-gray-400 focus:border-blue-600 focus:ring-blue-600';
@endphp
<form method="POST" action="{{ $dbAction }}" class="space-y-3">
    @csrf

    @if($dbPut)
        @method('PUT')
    @endif

    <div>
        <label for="{{ $dbId }}-host" class="{{ $dbLabel }}">DB Host</label>
        <input id="{{ $dbId }}-host" type="text" name="db_host" value="{{ $oldStr('db_host', $entity->db_host) }}" class="{{ $dbInput }}" placeholder="e.g. 127.0.0.1" required>
    </div>

    <div>
        <label for="{{ $dbId }}-port" class="{{ $dbLabel }}">DB Port</label>
        <input id="{{ $dbId }}-port" type="text" name="db_port" value="{{ $oldStr('db_port', $entity->db_port) }}" class="{{ $dbInput }}" placeholder="e.g. 3306" required>
    </div>

    <div>
        <label for="{{ $dbId }}-name" class="{{ $dbLabel }}">DB Name</label>
        <input id="{{ $dbId }}-name" type="text" name="db_name" value="{{ $oldStr('db_name', $entity->db_name) }}" class="{{ $dbInput }}" required>
    </div>

    <div>
        <label for="{{ $dbId }}-username" class="{{ $dbLabel }}">DB Username</label>
        <input id="{{ $dbId }}-username" type="text" name="db_username" value="{{ $oldStr('db_username', $entity->db_username) }}" class="{{ $dbInput }}" required>
    </div>

    <div>
        <label for="{{ $dbId }}-password" class="{{ $dbLabel }}">DB Password</label>
        <input id="{{ $dbId }}-password" type="password" name="db_password" class="{{ $dbInput }}" autocomplete="new-password" aria-describedby="{{ $dbId }}-password-help">
        <p id="{{ $dbId }}-password-help" class="mt-1 text-xs text-gray-600">Leave blank to keep the current password.</p>
    </div>

    <div>
        <label for="{{ $dbId }}-link" class="{{ $dbLabel }}">Connection URL</label>
        <input id="{{ $dbId }}-link" type="url" name="link" value="{{ $oldStr('link', $entity->link) }}" class="{{ $dbInput }}" placeholder="https://example.com">
    </div>

    <div class="pt-1">
        <button type="submit" class="btn-primary btn-sm">Save DB info</button>
    </div>
</form>
