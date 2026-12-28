<x-mail::message>
# Backups needing attention

<x-mail::table>
| Client | Backup | State | Last success |
|:--|:--|:--|:--|
@foreach($targets as $target)
| {{ $target->client->name }}{{ $target->branch ? ' · ' . $target->branch->name : '' }} | {{ $target->name }} | {{ $target->healthLabel() }} | {{ $target->last_success_at?->format('Y-m-d H:i') ?? 'never' }} |
@endforeach
</x-mail::table>

<x-mail::button :url="route('backups.index', ['show' => 'at_risk'])">
Open backups
</x-mail::button>

{{ config('app.name') }}
</x-mail::message>
