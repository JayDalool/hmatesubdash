{{-- resources/views/dashboard.blade.php --}}
<x-app-layout>
    @php
        $now = \Carbon\Carbon::now();

        $activeClients = $clients->filter(function ($client) use ($now) {
            return $client->subscription_end_date
                && \Carbon\Carbon::parse($client->subscription_end_date)->greaterThan($now->copy()->addMonths(3));
        })->count();

        $expiringClients = $clients->filter(function ($client) use ($now) {
            return $client->subscription_end_date
                && \Carbon\Carbon::parse($client->subscription_end_date)->greaterThanOrEqualTo($now)
                && \Carbon\Carbon::parse($client->subscription_end_date)->lessThanOrEqualTo($now->copy()->addMonths(3));
        })->count();

        $expiredClients = $clients->filter(function ($client) use ($now) {
            return !$client->subscription_end_date || \Carbon\Carbon::parse($client->subscription_end_date)->lt($now);
        })->count();

        $recentClients = $clients->take(5);

        $attentionClients = $clients->filter(function ($client) use ($now) {
            if (!$client->subscription_end_date) {
                return true;
            }

            return \Carbon\Carbon::parse($client->subscription_end_date)->lessThanOrEqualTo($now->copy()->addMonths(3));
        })->take(6);
    @endphp

    <div class="flex min-h-screen bg-slate-50">
        @include('layouts.sidebar')

        <main class="flex-1 p-6 lg:p-8 space-y-8">
            {{-- Header --}}
            <section class="rounded-3xl bg-gradient-to-r from-indigo-600 via-blue-600 to-cyan-500 text-white shadow-xl px-6 py-7">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
                    <div>
                        <p class="text-sm text-blue-100 mb-2">Overview</p>
                        <h1 class="text-3xl font-bold tracking-tight">Subscription Dashboard</h1>
                        <p class="mt-2 text-sm text-blue-100 max-w-2xl">
                            Monitor clients, track subscription health, and manage real product license expiry alerts.
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        @can('clients.edit')
                        <a href="{{ route('clients.create') }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">
                            + Add Client
                        </a>
                        @endcan
                        <a href="{{ route('clients.index') }}" class="btn-ghost !bg-white/10 !text-white hover:!bg-white/20">
                            View All Clients
                        </a>
                    </div>
                </div>
            </section>

            {{-- Summary Cards --}}
            <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
                    <p class="text-sm text-slate-500">Total Clients</p>
                    <h3 class="mt-2 text-3xl font-bold text-slate-900">{{ $clients->count() }}</h3>
                    <p class="mt-2 text-xs text-slate-400">All registered client accounts</p>
                </div>

                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
                    <p class="text-sm text-slate-500">Active</p>
                    <h3 class="mt-2 text-3xl font-bold text-emerald-600">{{ $activeClients }}</h3>
                    <p class="mt-2 text-xs text-slate-400">Healthy subscriptions</p>
                </div>

                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
                    <p class="text-sm text-slate-500">Expiring Soon</p>
                    <h3 class="mt-2 text-3xl font-bold text-amber-500">{{ $expiringClients }}</h3>
                    <p class="mt-2 text-xs text-slate-400">Need follow-up soon</p>
                </div>

                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
                    <p class="text-sm text-slate-500">Expired</p>
                    <h3 class="mt-2 text-3xl font-bold text-rose-600">{{ $expiredClients }}</h3>
                    <p class="mt-2 text-xs text-slate-400">Require immediate action</p>
                </div>
            </section>

            {{-- Product License Alert Cards --}}
            <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4">
                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
                    <p class="text-sm text-slate-500">Total Licenses</p>
                    <h3 class="mt-2 text-3xl font-bold text-slate-900">{{ $totalLicenseCount ?? 0 }}</h3>
                    <p class="mt-2 text-xs text-slate-400">All client product licenses</p>
                </div>

                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
                    <p class="text-sm text-slate-500">Expiring Product Licenses</p>
                    <h3 class="mt-2 text-3xl font-bold text-amber-600">{{ $expiringLicenseCount ?? 0 }}</h3>
                    <a href="{{ route('expiry-alerts.index', ['status' => 'expiring']) }}" class="mt-2 inline-block text-xs font-medium text-indigo-600 hover:text-indigo-800">
                        View expiring alerts →
                    </a>
                </div>

                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
                    <p class="text-sm text-slate-500">Expired Product Licenses</p>
                    <h3 class="mt-2 text-3xl font-bold text-rose-600">{{ $expiredLicenseCount ?? 0 }}</h3>
                    <a href="{{ route('expiry-alerts.index', ['status' => 'expired']) }}" class="mt-2 inline-block text-xs font-medium text-indigo-600 hover:text-indigo-800">
                        View expired alerts →
                    </a>
                </div>
            </section>

            {{-- Search and Actions --}}
            <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-4">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                    <div>
                        <h2 class="text-lg font-semibold text-slate-900">Client Summary</h2>
                        <p class="text-sm text-slate-500">Quick search and access to current client records.</p>
                    </div>

                    <div class="flex flex-col sm:flex-row gap-2 w-full lg:w-auto">
                        <form method="GET" action="{{ route('dashboard') }}" class="flex gap-2 w-full">
                            <input
                                type="text"
                                name="q"
                                value="{{ request('q') }}"
                                placeholder="Search clients..."
                                class="w-full sm:w-72 rounded-xl border border-slate-300 px-4 py-2.5 text-sm shadow-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500"
                            >
                            <button type="submit" class="btn-primary btn-sm">
                                Search
                            </button>
                        </form>
                    </div>
                </div>
            </section>

            {{-- Two-column widgets --}}
            <section class="grid grid-cols-1 xl:grid-cols-3 gap-6">
                {{-- Recent Clients --}}
                <div class="xl:col-span-2 bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <h3 class="text-lg font-semibold text-slate-900">Recent / Current Clients</h3>
                            <p class="text-sm text-slate-500">A quick snapshot of the latest client records.</p>
                        </div>
                        <a href="{{ route('clients.index') }}" class="btn-secondary btn-sm">
                            View All
                        </a>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead>
                                <tr class="border-b border-slate-200 text-slate-500">
                                    <th class="text-left py-3 pr-4 font-semibold">Client</th>
                                    <th class="text-left py-3 pr-4 font-semibold">Start</th>
                                    <th class="text-left py-3 pr-4 font-semibold">End</th>
                                    <th class="text-left py-3 pr-4 font-semibold">Status</th>
                                    <th class="text-right py-3 font-semibold">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($recentClients as $client)
                                    @php
                                        $end = $client->subscription_end_date ? \Carbon\Carbon::parse($client->subscription_end_date) : null;

                                        if (!$end || $now->gt($end)) {
                                            $statusText = 'Expired';
                                            $statusClass = 'bg-rose-100 text-rose-700';
                                        } elseif ($now->diffInMonths($end) <= 3) {
                                            $statusText = 'Expiring';
                                            $statusClass = 'bg-amber-100 text-amber-700';
                                        } else {
                                            $statusText = 'Active';
                                            $statusClass = 'bg-emerald-100 text-emerald-700';
                                        }
                                    @endphp

                                    <tr class="border-b border-slate-100">
                                        <td class="py-3 pr-4">
                                            <div>
                                                <div class="font-semibold text-slate-900">{{ $client->name }}</div>
                                                @can('credentials.view')
                                                <div class="text-xs text-slate-500">{{ $client->db_host }}</div>
                                                @endcan
                                            </div>
                                        </td>
                                        <td class="py-3 pr-4 text-slate-600">{{ $client->subscription_start_date ?? 'N/A' }}</td>
                                        <td class="py-3 pr-4 text-slate-600">{{ $client->subscription_end_date ?? 'N/A' }}</td>
                                        <td class="py-3 pr-4">
                                            <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $statusClass }}">
                                                {{ $statusText }}
                                            </span>
                                        </td>
                                        <td class="py-3 text-right">
                                            <a href="{{ route('clients.show', $client) }}" class="btn-secondary btn-sm">
                                                Open
                                            </a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="py-6 text-center text-slate-500">No clients found.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- Needs Attention --}}
                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
                    <div class="mb-4">
                        <h3 class="text-lg font-semibold text-slate-900">Needs Attention</h3>
                        <p class="text-sm text-slate-500">Clients with expired or near-expiry subscriptions.</p>
                    </div>

                    <div class="space-y-3">
                        @forelse($attentionClients as $client)
                            @php
                                $end = $client->subscription_end_date ? \Carbon\Carbon::parse($client->subscription_end_date) : null;
                                $isExpired = !$end || $now->gt($end);
                            @endphp

                            <a href="{{ route('clients.show', $client) }}" class="block rounded-xl border border-slate-200 p-4 hover:bg-slate-50 transition">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <h4 class="font-semibold text-slate-900">{{ $client->name }}</h4>
                                        <p class="text-xs text-slate-500 mt-1">
                                            End Date: {{ $client->subscription_end_date ?? 'N/A' }}
                                        </p>
                                    </div>

                                    <span class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $isExpired ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-700' }}">
                                        {{ $isExpired ? 'Expired' : 'Expiring' }}
                                    </span>
                                </div>
                            </a>
                        @empty
                            <div class="rounded-xl border border-dashed border-slate-300 p-5 text-sm text-slate-500">
                                No urgent subscription issues right now.
                            </div>
                        @endforelse
                    </div>
                </div>
            </section>

            {{-- Existing Client Cards --}}
            <section class="space-y-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="text-lg font-semibold text-slate-900">Client Cards</h2>
                        <p class="text-sm text-slate-500">Existing client data, preserved with current actions.</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 2xl:grid-cols-3 gap-4">
                    @forelse($clients as $client)
                        @php
                            $end = $client->subscription_end_date ? \Carbon\Carbon::parse($client->subscription_end_date) : null;

                            if (!$end || $now->gt($end)) {
                                $status = ['Expired', 'bg-rose-100 text-rose-700'];
                            } elseif ($now->diffInMonths($end) <= 3) {
                                $status = ['Expiring', 'bg-amber-100 text-amber-700'];
                            } else {
                                $status = ['Active', 'bg-emerald-100 text-emerald-700'];
                            }
                        @endphp

                        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 hover:shadow-md transition">
                            <a href="{{ route('clients.show', $client) }}" class="block p-5 space-y-3">
                                <div class="flex items-center gap-3">
                                    @if($client->logo_path)
                                        <img src="{{ asset('storage/'.$client->logo_path) }}" class="h-11 w-11 rounded-full object-cover" alt="Logo" />
                                    @else
                                        <div class="h-11 w-11 rounded-full bg-slate-200 flex items-center justify-center text-sm font-bold text-slate-700">
                                            {{ strtoupper(substr($client->name, 0, 1)) }}
                                        </div>
                                    @endif

                                    <div>
                                        <h3 class="font-semibold text-slate-900">{{ $client->name }}</h3>
                                        @can('credentials.view')
                                        <p class="text-xs text-slate-500">{{ $client->db_host }}</p>
                                        @endcan
                                    </div>
                                </div>

                                <div class="text-xs text-slate-600 space-y-1">
                                    <p><strong>Start:</strong> {{ $client->subscription_start_date ?? 'N/A' }}</p>
                                    <p><strong>End:</strong> {{ $client->subscription_end_date ?? 'N/A' }}</p>
                                    <p><strong>Price/mo:</strong> ${{ $client->price_per_month ?? '0.00' }}</p>
                                </div>

                                <span class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $status[1] }}">
                                    {{ $status[0] }}
                                </span>
                            </a>

                            <div class="flex justify-end gap-2 p-4 bg-slate-50 rounded-b-2xl border-t border-slate-100">
                                @can('clients.edit')
                                <a href="{{ route('clients.edit', $client) }}" class="btn-primary btn-sm">
                                    Edit
                                </a>
                                @endcan

                                @can('clients.delete')
                                <form action="{{ route('clients.destroy', $client) }}" method="POST" onsubmit="return confirm('Are you sure?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn-danger btn-sm">
                                        Delete
                                    </button>
                                </form>
                                @endcan
                            </div>
                        </div>
                    @empty
                        <div class="col-span-full rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-slate-500">
                            No clients found matching your search.
                        </div>
                    @endforelse
                </div>
            </section>
        </main>
    </div>
</x-app-layout>
