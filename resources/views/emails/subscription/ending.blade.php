<x-mail::message>
# {{ $subscription->client->name }}

{{ $forCustomer ? 'Your' : 'The' }} **{{ $subscription->product?->name }}**{{ $subscription->plan ? ' ' . $subscription->plan->name : '' }} subscription{{ $subscription->branch ? ' for ' . $subscription->branch->name : '' }}
{{ $daysLeft === 0 ? 'ends today' : 'ends on ' . $subscription->end_date->format('j F Y') . ' (' . $daysLeft . ' day' . ($daysLeft === 1 ? '' : 's') . ' from now)' }}.

<x-mail::table>
| | |
|:--|:--|
| Product | {{ $subscription->product?->name }} |
@if($subscription->plan)
| Plan | {{ $subscription->plan->name }} |
@endif
@if($subscription->branch)
| Branch | {{ $subscription->branch->name }} |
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
