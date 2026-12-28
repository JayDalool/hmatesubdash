<x-mail::message>
# New ticket {{ $ticket->number }}

**{{ $ticket->subject }}**

- Client: {{ $ticket->client->name }}{{ $ticket->branch ? ' · ' . $ticket->branch->name : '' }}
- Priority: {{ $ticket->priorityLabel() }}
- Reported by: {{ $ticket->reporter_name ?? 'not given' }}

<x-mail::button :url="route('tickets.show', $ticket)">
Open ticket
</x-mail::button>

{{ config('app.name') }}
</x-mail::message>
