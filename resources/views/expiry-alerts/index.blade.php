<x-app-layout>
    <div class="flex min-h-screen bg-slate-50">
        @include('layouts.sidebar')

        <div class="flex-1 min-w-0 p-6 lg:p-8 space-y-6">

            {{-- Header --}}
            <section class="rounded-3xl bg-gradient-to-r from-indigo-600 via-blue-600 to-cyan-500 text-white shadow-xl px-6 py-7">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
                    <div>
                        <p class="text-sm text-blue-100 mb-2">License Monitoring</p>
                        <h1 class="text-3xl font-bold tracking-tight">Expiry Alerts</h1>
                        <p class="mt-2 text-sm text-blue-100 max-w-2xl">
                            Track expired and expiring product licenses across all clients.
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('licenses.index') }}"
                           class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">
                            View All Licenses
                        </a>
                    </div>
                </div>
            </section>

            {{-- Filters --}}
            <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-4">
                <form method="GET"
                      action="{{ route('expiry-alerts.index') }}"
                      class="flex flex-col sm:flex-row gap-2">

                    <input
                        type="text"
                        name="q"
                        value="{{ $search ?? '' }}"
                        placeholder="Search by client, product, or license key..."
                        class="w-full sm:w-80 rounded-xl border border-slate-300 px-4 py-2.5 text-sm shadow-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500"
                    >

                    <select
                        name="status"
                        class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm shadow-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500"
                    >
                        <option value="">All Alerts</option>

                        <option value="expiring"
                            {{ ($status ?? '') === 'expiring' ? 'selected' : '' }}>
                            Expiring
                        </option>

                        <option value="expired"
                            {{ ($status ?? '') === 'expired' ? 'selected' : '' }}>
                            Expired
                        </option>

                    </select>

                    <button type="submit"
                            class="btn-primary btn-sm">
                        Filter
                    </button>

                    @if(!empty($search) || !empty($status))
                        <a href="{{ route('expiry-alerts.index') }}"
                           class="btn-ghost btn-sm">
                            Reset
                        </a>
                    @endif

                </form>
            </section>

            {{-- Table --}}
            <section class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">

                <div class="overflow-x-auto">

                    <table class="min-w-full text-sm">

                        <thead class="bg-slate-50 border-b border-slate-200">
                            <tr class="text-slate-600">
                                <th class="text-left px-6 py-4 font-semibold">Client</th>
                                <th class="text-left px-6 py-4 font-semibold">Product</th>
                                <th class="text-left px-6 py-4 font-semibold">License Key</th>
                                <th class="text-left px-6 py-4 font-semibold">End Date</th>
                                <th class="text-left px-6 py-4 font-semibold">Days Left</th>
                                <th class="text-left px-6 py-4 font-semibold">Status</th>
                                <th class="text-right px-6 py-4 font-semibold">Actions</th>
                            </tr>
                        </thead>

                        <tbody>

                            @forelse($licenses as $license)

                                @php

                                    $badge = match($license->calculated_status) {
                                        'expiring' => 'bg-amber-100 text-amber-700',
                                        'expired' => 'bg-rose-100 text-rose-700',
                                        default => 'bg-slate-100 text-slate-700',
                                    };

                                    if (is_null($license->days_until_expiry)) {
                                        $daysColor = 'text-slate-500';
                                    } elseif ($license->days_until_expiry < 0) {
                                        $daysColor = 'text-rose-600 font-semibold';
                                    } elseif ($license->days_until_expiry <= 30) {
                                        $daysColor = 'text-amber-600 font-semibold';
                                    } else {
                                        $daysColor = 'text-slate-600';
                                    }

                                @endphp

                                <tr class="border-b border-slate-100">

                                    <td class="px-6 py-4 font-medium text-slate-900">
                                        {{ $license->client->name }}{{ $license->branch ? ' · ' . $license->branch->name : '' }}
                                    </td>

                                    <td class="px-6 py-4 text-slate-700">
                                        {{ $license->product->name }}
                                    </td>

                                    <td class="px-6 py-4 text-slate-600">
                                        {{ $license->license_key ?: '—' }}
                                    </td>

                                    <td class="px-6 py-4 text-slate-600">
                                        {{ $license->end_date?->format('Y-m-d') ?? '—' }}
                                    </td>

                                    <td class="px-6 py-4 {{ $daysColor }}">

                                        @if(is_null($license->days_until_expiry))
                                            —
                                        @elseif($license->days_until_expiry < 0)
                                            Expired
                                        @else
                                            {{ $license->days_until_expiry }}
                                        @endif

                                    </td>

                                    <td class="px-6 py-4">
                                        <span class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $badge }}">
                                            {{ ucfirst($license->calculated_status) }}
                                        </span>
                                    </td>

                                    <td class="px-6 py-4">
                                        <div class="flex justify-end gap-2">

                                            <a href="{{ route('clients.show', $license->client_id) }}?tab=product-licenses"
                                               class="btn-ghost btn-sm">
                                                Client
                                            </a>

                                            @can('subscriptions.edit')
                                            <a href="{{ route('licenses.edit', $license) }}"
                                               class="btn-primary btn-sm">
                                                Edit
                                            </a>
                                            @endcan

                                        </div>
                                    </td>

                                </tr>

                            @empty

                                <tr>
                                    <td colspan="7"
                                        class="px-6 py-10 text-center text-slate-500">
                                        No expiry alerts found.
                                    </td>
                                </tr>

                            @endforelse

                        </tbody>

                    </table>

                </div>

            </section>

        </div>
    </div>
</x-app-layout>
