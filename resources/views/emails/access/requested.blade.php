<x-mail::message>
# Live access request {{ $access->number }}

**{{ $access->requester->name }}** asks for {{ $access->requested_minutes }} minutes of access to
**{{ $access->client->name }}** ({{ $access->environment }}) for {{ $access->technician->name }}.

**Reason:** {{ $access->reason }}

**Scope:** {{ $access->scope }}

<x-mail::button :url="route('access.show', $access)">
Review the request
</x-mail::button>

{{ config('app.name') }}
</x-mail::message>
