{{-- Role-aware figures. Each block exists only when the user may see that area (App\Support\Overview). --}}
@php
    $card = 'bg-white rounded-2xl border border-slate-200 shadow-sm p-5';
    $statusLabels = ['active' => 'Active', 'expiring' => 'Expiring', 'expired' => 'Expired', 'suspended' => 'Suspended', 'cancelled' => 'Cancelled', 'terminated' => 'Terminated'];
@endphp
<section class="space-y-4">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
        <h2 class="text-lg font-semibold text-slate-900">Overview</h2>
        <form method="GET" action="{{ route('dashboard') }}" class="flex gap-2">
            <select name="product_id" class="input" aria-label="Product" onchange="this.form.submit()">
                <option value="">All products</option>
                @foreach($overview['products'] as $product)
                    <option value="{{ $product->id }}" @selected($overview['product_id'] === $product->id)>{{ $product->name }}</option>
                @endforeach
            </select>
            <noscript><button class="btn-secondary">Show</button></noscript>
        </form>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <div class="{{ $card }}">
            <h3 class="font-semibold text-slate-900 mb-2">Subscriptions by status</h3>
            <dl class="grid grid-cols-2 gap-y-1 text-sm">
                @foreach($statusLabels as $key => $label)
                    <dt class="text-slate-500">{{ $label }}</dt><dd class="text-right font-semibold {{ in_array($key, ['expired', 'expiring']) && ($overview['subscriptions']['by_status'][$key] ?? 0) ? 'text-rose-600' : 'text-slate-900' }}">{{ $overview['subscriptions']['by_status'][$key] ?? 0 }}</dd>
                @endforeach
            </dl>
        </div>
        <div class="{{ $card }}">
            <h3 class="font-semibold text-slate-900 mb-2">By product and plan</h3>
            <dl class="grid grid-cols-2 gap-y-1 text-sm">
                @forelse($overview['subscriptions']['by_plan'] as $name => $count)
                    <dt class="text-slate-500 truncate">{{ $name }}</dt><dd class="text-right font-semibold text-slate-900">{{ $count }}</dd>
                @empty
                    <dt class="text-slate-500 col-span-2">No subscriptions.</dt>
                @endforelse
            </dl>
        </div>
        <div class="{{ $card }}">
            <h3 class="font-semibold text-slate-900 mb-2">Renewals in the next 30 days</h3>
            <ul class="text-sm space-y-1">
                @forelse($overview['subscriptions']['renewals'] as $sub)
                    <li class="flex justify-between gap-2"><a href="{{ route('clients.show', $sub->client_id) }}" class="text-indigo-700 hover:underline truncate">{{ $sub->client?->name }}{{ $sub->branch ? ' · ' . $sub->branch->name : '' }}</a><span class="text-slate-500 whitespace-nowrap">{{ $sub->end_date->format('M j') }}</span></li>
                @empty
                    <li class="text-slate-500">None.</li>
                @endforelse
            </ul>
            <a href="{{ route('reports.show', 'renewals') }}" class="mt-2 inline-block text-sm text-indigo-700 hover:underline">Renewals report →</a>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4">
        @isset($overview['commercial'])
            <a href="{{ route('contracts.index') }}" class="{{ $card }} hover:bg-slate-50">
                <h3 class="font-semibold text-slate-900 mb-2">Contracts</h3>
                <p class="text-sm text-slate-500">Open balance</p>
                <p class="text-xl font-bold text-slate-900">{{ \App\Support\Money::formatTotals($overview['commercial']['balance']) }}</p>
                <p class="mt-1 text-sm {{ $overview['commercial']['overdue_contracts'] ? 'text-rose-600 font-semibold' : 'text-slate-500' }}">Overdue: {{ \App\Support\Money::formatTotals($overview['commercial']['overdue']) }} ({{ $overview['commercial']['overdue_contracts'] }} {{ Str::plural('contract', $overview['commercial']['overdue_contracts']) }})</p>
                <p class="text-xs text-slate-500">{{ $overview['commercial']['open_contracts'] }} open · value {{ \App\Support\Money::formatTotals($overview['commercial']['value']) }}</p>
            </a>
        @endisset
        @isset($overview['payments'])
            <div class="{{ $card }}">
                <h3 class="font-semibold text-slate-900 mb-2">Payments received</h3>
                <p class="text-sm text-slate-500">This month</p>
                <p class="text-xl font-bold text-slate-900">{{ \App\Support\Money::formatTotals($overview['payments']['this_month']) }}</p>
                <p class="text-xs text-slate-500">Last month {{ \App\Support\Money::formatTotals($overview['payments']['last_month']) }}</p>
            </div>
        @endisset
        @isset($overview['tickets'])
            <a href="{{ route('tickets.index') }}" class="{{ $card }} hover:bg-slate-50">
                <h3 class="font-semibold text-slate-900 mb-2">Support tickets</h3>
                <p class="text-xl font-bold text-slate-900">{{ $overview['tickets']['open'] }} open</p>
                <p class="text-sm {{ $overview['tickets']['overdue'] ? 'text-rose-600 font-semibold' : 'text-slate-500' }}">{{ $overview['tickets']['overdue'] }} past target · {{ $overview['tickets']['critical'] }} critical</p>
                <p class="text-xs text-slate-500">{{ $overview['tickets']['unassigned'] }} unassigned · {{ $overview['tickets']['mine'] }} assigned to you</p>
            </a>
        @endisset
        @isset($overview['backups'])
            <a href="{{ route('backups.index', ['show' => 'at_risk']) }}" class="{{ $card }} hover:bg-slate-50">
                <h3 class="font-semibold text-slate-900 mb-2">Backups</h3>
                <p class="text-xl font-bold {{ $overview['backups']['at_risk'] ? 'text-rose-600' : 'text-slate-900' }}">{{ $overview['backups']['at_risk'] }} {{ $overview['backups']['at_risk'] === 1 ? 'needs' : 'need' }} attention</p>
                <p class="text-sm text-slate-500">of {{ $overview['backups']['tracked'] }} tracked · {{ $overview['backups']['overdue_followups'] }} overdue {{ Str::plural('follow-up', $overview['backups']['overdue_followups']) }}</p>
            </a>
        @endisset
        @isset($overview['leads'])
            <a href="{{ route('leads.index') }}" class="{{ $card }} hover:bg-slate-50">
                <h3 class="font-semibold text-slate-900 mb-2">Sales pipeline</h3>
                <p class="text-xl font-bold text-slate-900">{{ $overview['leads']['open'] }} open {{ Str::plural('lead', $overview['leads']['open']) }}</p>
                <p class="text-sm {{ $overview['leads']['due'] ? 'text-rose-600 font-semibold' : 'text-slate-500' }}">{{ $overview['leads']['due'] }} {{ Str::plural('follow-up', $overview['leads']['due']) }} due</p>
                <p class="text-xs text-slate-500">Expected {{ \App\Support\Money::formatTotals($overview['leads']['value']) }} · {{ $overview['leads']['won_this_month'] }} won this month</p>
            </a>
        @endisset
        @isset($overview['access'])
            <a href="{{ route('access.index') }}" class="{{ $card }} hover:bg-slate-50">
                <h3 class="font-semibold text-slate-900 mb-2">Live access</h3>
                <p class="text-xl font-bold {{ $overview['access']['pending'] ? 'text-amber-600' : 'text-slate-900' }}">{{ $overview['access']['pending'] }} waiting for approval</p>
                <p class="text-sm text-slate-500">{{ $overview['access']['live'] }} live now</p>
                <p class="text-xs {{ $overview['access']['summaries_owed'] ? 'text-rose-600' : 'text-slate-500' }}">{{ $overview['access']['summaries_owed'] }} work {{ Str::plural('summary', $overview['access']['summaries_owed']) }} missing</p>
            </a>
        @endisset
    </div>
</section>
