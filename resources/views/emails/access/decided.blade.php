@use('App\Support\MailMarkdown')
<x-mail::message>
@if($access->status === 'rejected')
# Live access {{ $access->number }} rejected

**{{ MailMarkdown::text($access->approver->name) }}** rejected the request for access to
**{{ MailMarkdown::text($access->client->name) }}**{{ MailMarkdown::text($access->branch ? ' · ' . $access->branch->name : '') }} ({{ $access->environment }}).

**Reason:** {{ MailMarkdown::text($access->decision_note) }}
@else
# Live access {{ $access->number }} approved

**{{ MailMarkdown::text($access->approver->name) }}** approved {{ $access->approved_minutes }} minutes{{ $access->approved_minutes < $access->requested_minutes ? ' (of ' . $access->requested_minutes . ' asked)' : '' }} of access to
**{{ MailMarkdown::text($access->client->name) }}**{{ MailMarkdown::text($access->branch ? ' · ' . $access->branch->name : '') }} ({{ $access->environment }}) for {{ MailMarkdown::text($access->technician->name) }}.

The window started at approval and ends at **{{ $access->expires_at->format('Y-m-d H:i') }}**.
{{ MailMarkdown::text($access->technician->name) }} starts the session from JCT HUB (*Start session* on the request) when connecting.
@if($access->decision_note)

**Note:** {{ MailMarkdown::text($access->decision_note) }}
@endif
@endif

<x-mail::button :url="route('access.show', $access)">
Open the request
</x-mail::button>

{{ config('app.name') }}
</x-mail::message>
