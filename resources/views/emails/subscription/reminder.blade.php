<x-mail::message>
# Subscription Reminder for {{ $client->name }}

Your subscription plan **{{ $plan->name }}** is expiring in **{{ $daysLeft }} day(s)**.

## Plan Details:
- **Price:** ${{ $plan->price }}
- **Duration:** {{ $plan->duration_days }} days

### Features:
@foreach(json_decode($plan->features) as $feature)
- {{ $feature }}
@endforeach

<x-mail::button :url="url('/')">
Visit Dashboard
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
