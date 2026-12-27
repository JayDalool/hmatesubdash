@props(['entity', 'type'])

@php
    $end = $entity->subscription_end_date ? \Carbon\Carbon::parse($entity->subscription_end_date) : null;
    $now = now();

    if ($entity->is_suspended ?? false) {
        $status = 'Suspended';
        $badge = 'bg-blue-100 text-blue-700';
    } elseif (!$end || $now->gt($end)) {
        $status = 'Expired';
        $badge = 'bg-rose-100 text-rose-700';
    } elseif ($now->diffInMonths($end) <= 3) {
        $status = 'Expiring Soon';
        $badge = 'bg-amber-100 text-amber-700';
    } else {
        $status = 'Active';
        $badge = 'bg-emerald-100 text-emerald-700';
    }
@endphp

<div class="space-y-4">
    <div>
        <span class="inline-block px-3 py-1 rounded-full text-sm font-medium {{ $badge }}">
            {{ $status }}
        </span>
    </div>

    <div id="db-view-{{ $type }}-{{ $entity->id }}" class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm text-gray-800">
        @can('credentials.view')
        <p><strong>DB Host:</strong> {{ $entity->db_host }}</p>
        <p><strong>Port:</strong> {{ $entity->db_port }}</p>
        <p><strong>Database:</strong> {{ $entity->db_name }}</p>
        <p><strong>Username:</strong> {{ $entity->db_username }}</p>
        <p><strong>Password:</strong> {{ $entity->db_password ? '********' : '-' }}</p>
        @endcan
        <p><strong>Status:</strong> {{ $entity->status ?: $status }}</p>
        <p><strong>Start:</strong> {{ optional($entity->subscription_start_date)->format('Y-m-d') }}</p>
        <p><strong>End:</strong> {{ optional($entity->subscription_end_date)->format('Y-m-d') }}</p>

        <p class="md:col-span-2">
            <strong>URL:</strong>
            @if($entity->link)
                <a href="{{ $entity->link }}" class="text-indigo-600 underline" target="_blank">
                    {{ $entity->link }}
                </a>
            @else
                -
            @endif
        </p>
    </div>

    @can('credentials.edit')
    <div id="db-edit-{{ $type }}-{{ $entity->id }}" class="hidden">
        <form method="POST"
              action="{{ $type === 'client'
                    ? route('clients.db.update', ['client' => $entity->id])
                    : route('branches.db.update', ['client' => $entity->client_id, 'branch' => $entity->id]) }}">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <input type="text" name="db_host" value="{{ old('db_host', $entity->db_host) }}" placeholder="DB Host" class="input" />
                <input type="text" name="db_port" value="{{ old('db_port', $entity->db_port) }}" placeholder="Port" class="input" />
                <input type="text" name="db_name" value="{{ old('db_name', $entity->db_name) }}" placeholder="Database" class="input" />
                <input type="text" name="db_username" value="{{ old('db_username', $entity->db_username) }}" placeholder="Username" class="input" />
                <div class="space-y-1">
                    <input type="password" name="db_password" placeholder="Password" class="input" autocomplete="new-password" />
                    <p class="text-xs text-slate-500">Leave blank to keep the current password.</p>
                </div>
                <input type="url" name="link" value="{{ old('link', $entity->link) }}" placeholder="https://example.com" class="input" />
                <input type="date" name="subscription_start_date" value="{{ old('subscription_start_date', optional($entity->subscription_start_date)->format('Y-m-d')) }}" class="input" />
                <input type="date" name="subscription_end_date" value="{{ old('subscription_end_date', optional($entity->subscription_end_date)->format('Y-m-d')) }}" class="input" />
            </div>

            <div class="mt-4 flex justify-end gap-2">
                <button type="submit" class="btn-primary text-sm">Save</button>
                <button type="button" onclick="toggleEdit('{{ $type }}-{{ $entity->id }}')" class="btn-secondary text-sm">Cancel</button>
            </div>
        </form>
    </div>

    <div>
        <button type="button" onclick="toggleEdit('{{ $type }}-{{ $entity->id }}')" class="btn-primary text-sm">Edit Info</button>
    </div>
    @endcan
</div>

<script>
    function toggleEdit(id) {
        document.getElementById('db-view-' + id).classList.toggle('hidden');
        document.getElementById('db-edit-' + id).classList.toggle('hidden');
    }
</script>
