@props(['entity', 'type'])

@php
  $status = \App\Models\ClientProductSubscription::statusLabel($entity->subscriptionStatus());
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
