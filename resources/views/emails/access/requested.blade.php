@use('App\Support\MailMarkdown')
<x-mail::message>
# Live access request {{ $access->number }}

**{{ MailMarkdown::text($access->requester->name) }}** asks for {{ $access->requested_minutes }} minutes of access to
**{{ MailMarkdown::text($access->client->name) }}** ({{ $access->environment }}) for {{ MailMarkdown::text($access->technician->name) }}.

**Reason:** {{ MailMarkdown::text($access->reason) }}

**Scope:** {{ MailMarkdown::text($access->scope) }}

<x-mail::button :url="route('access.show', $access)">
Review the request
</x-mail::button>

{{ config('app.name') }}
</x-mail::message>
