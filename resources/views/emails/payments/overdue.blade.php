@use('App\Support\MailMarkdown')
@php
    $contracts = $instalments->pluck('contract_id')->unique()->count();
@endphp
<x-mail::message>
# Overdue payments

{{ $instalments->count() }} {{ Str::plural('instalment', $instalments->count()) }} on {{ $contracts }} {{ Str::plural('contract', $contracts) }} past the due date, oldest first.

<x-mail::table>
| Client | Contract | Instalment | Due | Days late | Outstanding |
|:--|:--|:--|:--|--:|--:|
@foreach($instalments as $instalment)
| {{ MailMarkdown::text($instalment->contract->client?->name) }} | [{{ $instalment->contract->number }}]({{ route('contracts.show', $instalment->contract) }}){{ $instalment->contract->status === 'draft' ? ' (draft)' : '' }} | {{ MailMarkdown::text($instalment->description ?: ($instalment->contract->instalments->search($instalment, true) + 1) . ' of ' . $instalment->contract->instalments->count()) }}{{ MailMarkdown::text($instalment->invoice_reference ? ' · invoice ' . $instalment->invoice_reference : '') }} | {{ $instalment->due_date->format('Y-m-d') }} | {{ (int) $instalment->due_date->diffInDays(today()) }} | {{ \App\Support\Money::format($instalment->outstanding(), $instalment->contract->currency) }} |
@endforeach
</x-mail::table>

**Total overdue:** {{ \App\Support\Money::formatTotals($totals) }}

<x-mail::button :url="route('contracts.index', ['view' => 'overdue'])">
Open overdue contracts
</x-mail::button>

{{ config('app.name') }}
</x-mail::message>
