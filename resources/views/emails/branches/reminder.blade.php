<x-mail::message>
# Subscription Reminder

Hello {{ $branch->name }},

This is a reminder that your current subscription plan ({{ $plan->name }}) will expire in {{ $daysLeft }} day(s).

<x-mail::button :url="''">
Renew Now
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
