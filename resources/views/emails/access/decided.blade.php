<x-mail::message>
@if($access->status === 'rejected')
# Live access {{ $access->number }} rejected

**{{ $access->approver->name }}** rejected the request for access to
**{{ $access->client->name }}**{{ $access->branch ? ' · ' . $access->branch->name : '' }} ({{ $access->environment }}).

**Reason:** {{ $access->decision_note }}
@else
# Live access {{ $access->number }} approved

**{{ $access->approver->name }}** approved {{ $access->approved_minutes }} minutes{{ $access->approved_minutes < $access->requested_minutes ? ' (of ' . $access->requested_minutes . ' asked)' : '' }} of access to
**{{ $access->client->name }}**{{ $access->branch ? ' · ' . $access->branch->name : '' }} ({{ $access->environment }}) for {{ $access->technician->name }}.

The window started at approval and ends at **{{ $access->expires_at->format('Y-m-d H:i') }}**.
{{ $access->technician->name }} starts the session from JCT HUB (*Start session* on the request) when connecting.
@if($access->decision_note)

**Note:** {{ $access->decision_note }}
@endif
@endif

<x-mail::button :url="route('access.show', $access)">
Open the request
</x-mail::button>

{{ config('app.name') }}
</x-mail::message>
