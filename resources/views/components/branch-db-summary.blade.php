@props(['entity', 'type'])

@php
  $now = now();
  $end = $entity->subscription_end_date ? \Carbon\Carbon::parse($entity->subscription_end_date) : null;
  $status = $entity->is_suspended ? 'Suspended' : (!$end || $now->gt($end) ? 'Expired' : ($now->diffInMonths($end) <= 3 ? 'Expiring Soon' : 'Active'));
@endphp

<div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm text-gray-800">
  @can('credentials.view')
  <p><strong>DB Host:</strong> {{ $entity->db_host }}</p>
  <p><strong>Port:</strong> {{ $entity->db_port }}</p>
  <p><strong>Database:</strong> {{ $entity->db_name }}</p>
  <p><strong>Username:</strong> {{ $entity->db_username }}</p>
  <p><strong>Password:</strong> {{ $entity->db_password ? '********' : '-' }}</p>
  @endcan
  <p><strong>Status:</strong> {{ $status }}</p>
</div>
