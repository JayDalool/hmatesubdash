@use('App\Support\MailMarkdown')
<x-mail::message>
# {{ MailMarkdown::text($subscription->client->name) }}

{{ $forCustomer ? 'Your' : 'The' }} **{{ MailMarkdown::text($subscription->product?->name) }}**{{ MailMarkdown::text($subscription->plan ? ' ' . $subscription->plan->name : '') }} subscription{{ MailMarkdown::text($subscription->branch ? ' for ' . $subscription->branch->name : '') }}
{{ $daysLeft === 0 ? 'ends today' : 'ends on ' . $subscription->end_date->format('j F Y') . ' (' . $daysLeft . ' day' . ($daysLeft === 1 ? '' : 's') . ' from now)' }}.

<x-mail::table>
| | |
|:--|:--|
| Product | {{ MailMarkdown::cell($subscription->product?->name) }} |
@if($subscription->plan)
| Plan | {{ MailMarkdown::cell($subscription->plan->name) }} |
@endif
@if($subscription->branch)
| Branch | {{ MailMarkdown::cell($subscription->branch->name) }} |
@endif
| Ends | {{ $subscription->end_date->format('j F Y') }} |
@if($subscription->price !== null)
| Renewal price | {{ number_format((float) $subscription->price, 2) }} {{ $subscription->term === 'annual' ? 'per year' : 'per month' }} |
@endif
</x-mail::table>

@if($forCustomer)
To renew, reply to this email or contact your JCT account manager.
@else
<x-mail::button :url="route('clients.show', $subscription->client_id)">
Open client
</x-mail::button>
@endif

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
