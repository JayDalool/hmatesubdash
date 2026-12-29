@props(['entity', 'type'])

{{-- The database connection on the branch page's Info tab, for users who may view credentials; the
     password is never shown. Edit opens the DB info tab (credentials.edit). The status is in the
     page header and the summary beside this card. --}}
@can('credentials.view')
    <section class="min-w-0 rounded-[10px] border border-black/[.08] bg-white px-4 py-4 sm:px-[18px]" aria-labelledby="db-summary-heading">
        <div class="flex items-baseline gap-2">
            <h2 id="db-summary-heading" class="text-sm font-semibold">Database connection</h2>
            @can('credentials.edit')
                <a href="{{ route('branches.show', [$entity->client_id, $entity->id, 'tab' => 'db']) }}" @click.prevent="open('db')"
                   class="ml-auto rounded-sm text-[13px] text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">Edit</a>
            @endcan
        </div>
        <dl class="mt-2.5 grid grid-cols-[max-content_minmax(0,1fr)] gap-x-4 gap-y-1.5 text-[13px]">
            <dt class="text-gray-600">Host</dt><dd class="break-all">{{ $entity->db_host ?: '—' }}</dd>
            <dt class="text-gray-600">Port</dt><dd>{{ $entity->db_port ?: '—' }}</dd>
            <dt class="text-gray-600">Database</dt><dd class="break-all">{{ $entity->db_name ?: '—' }}</dd>
            <dt class="text-gray-600">User</dt><dd class="break-all">{{ $entity->db_username ?: '—' }}</dd>
            <dt class="text-gray-600">Password</dt><dd>{{ $entity->db_password ? 'Saved (hidden)' : 'Not set' }}</dd>
        </dl>
    </section>
@endcan
