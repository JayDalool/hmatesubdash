@use('App\Support\MailMarkdown')
<x-mail::message>
# New ticket {{ $ticket->number }}

**{{ MailMarkdown::text($ticket->subject) }}**

- Client: {{ MailMarkdown::text($ticket->client->name) }}{{ MailMarkdown::text($ticket->branch ? ' · ' . $ticket->branch->name : '') }}
- Priority: {{ $ticket->priorityLabel() }}
- Reported by: {{ MailMarkdown::text($ticket->reporter_name ?? 'not given') }}

<x-mail::button :url="route('tickets.show', $ticket)">
Open ticket
</x-mail::button>

{{ config('app.name') }}
</x-mail::message>
