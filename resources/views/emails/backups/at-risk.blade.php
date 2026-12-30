@use('App\Support\MailMarkdown')
<x-mail::message>
# Backups needing attention

<x-mail::table>
| Client | Backup | State | Last success |
|:--|:--|:--|:--|
@foreach($targets as $target)
| {{ MailMarkdown::text($target->client->name) }}{{ MailMarkdown::text($target->branch ? ' · ' . $target->branch->name : '') }} | {{ MailMarkdown::text($target->name) }} | {{ $target->healthLabel() }} | {{ $target->last_success_at?->format('Y-m-d H:i') ?? 'never' }} |
@endforeach
</x-mail::table>

<x-mail::button :url="route('backups.index', ['view' => 'at_risk'])">
Open backups
</x-mail::button>

{{ config('app.name') }}
</x-mail::message>
