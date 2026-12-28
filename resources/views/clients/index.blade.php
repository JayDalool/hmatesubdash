<x-app-layout>
    <div class="flex min-h-screen bg-slate-50">
        @include('layouts.sidebar')

        <div class="flex-1 min-w-0 p-6 lg:p-8 space-y-6">
            {{-- Hero Header --}}
            <section class="rounded-3xl bg-gradient-to-r from-indigo-600 via-blue-600 to-cyan-500 text-white shadow-xl px-6 py-7">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
                    <div>
                        <p class="text-sm text-blue-100 mb-2">Client Management</p>
                        <h1 class="text-3xl font-bold tracking-tight">All Clients</h1>
                        <p class="mt-2 text-sm text-blue-100 max-w-2xl">
                            Manage clients, monitor subscription status, and access each client workspace.
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        @can('clients.edit')
                        <a href="{{ route('clients.create') }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">
                            + Add Client
                        </a>
                        @endcan
                    </div>
                </div>
            </section>

            {{-- A refused delete comes back here; without this it would look as if nothing happened. --}}
            @if(session('success'))
                <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">{{ session('error') }}</div>
            @endif

            {{-- Search + Stats --}}
            <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-4 space-y-5">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                    <div>
                        <h2 class="text-lg font-semibold text-slate-900">Client Directory</h2>
                        <p class="text-sm text-slate-500">Search and browse all registered clients.</p>
                    </div>

                    <form method="GET" action="{{ route('clients.index') }}" class="flex gap-2 w-full lg:w-auto">
                        <input
                            type="text"
                            name="q"
                            placeholder="Search clients..."
                            value="{{ $search }}"
                            class="w-full lg:w-72 rounded-xl border border-slate-300 px-4 py-2.5 text-sm shadow-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500"
                        />
                        <button type="submit" class="btn-primary btn-sm">
                            Search
                        </button>
                        @if($search !== '')
                            <a href="{{ route('clients.index') }}" class="btn-ghost btn-sm">Reset</a>
                        @endif
                    </form>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                    <div class="bg-indigo-50 text-indigo-700 rounded-2xl shadow-sm px-4 py-4 flex items-center gap-3 border border-indigo-100">
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m6-7a4 4 0 11-8 0a4 4 0 018 0z" />
                        </svg>
                        <div>
                            <h4 class="text-xl font-bold leading-none">{{ $clients->count() }}</h4>
                            <p class="text-xs mt-1">Total</p>
                        </div>
                    </div>

                    <div class="bg-emerald-50 text-emerald-700 rounded-2xl shadow-sm px-4 py-4 flex items-center gap-3 border border-emerald-100">
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2l4-4m6 2a9 9 0 11-18 0a9 9 0 0118 0z" />
                        </svg>
                        <div>
                            <h4 class="text-xl font-bold leading-none">{{ $activeCount }}</h4>
                            <p class="text-xs mt-1">Active</p>
                        </div>
                    </div>

                    <div class="bg-amber-50 text-amber-700 rounded-2xl shadow-sm px-4 py-4 flex items-center gap-3 border border-amber-100">
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0a9 9 0 0118 0z" />
                        </svg>
                        <div>
                            <h4 class="text-xl font-bold leading-none">{{ $expiringCount }}</h4>
                            <p class="text-xs mt-1">Expiring</p>
                        </div>
                    </div>

                    <div class="bg-rose-50 text-rose-700 rounded-2xl shadow-sm px-4 py-4 flex items-center gap-3 border border-rose-100">
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                        <div>
                            <h4 class="text-xl font-bold leading-none">{{ $expiredCount }}</h4>
                            <p class="text-xs mt-1">Expired</p>
                        </div>
                    </div>
                </div>
            </section>

            {{-- Client Grid --}}
            <section class="space-y-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="text-lg font-semibold text-slate-900">Client Cards</h2>
                        <p class="text-sm text-slate-500">Open, edit, or remove client records.</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 2xl:grid-cols-3 gap-4">
                    @forelse($clients as $client)
                        @php
                            $subscription = $client->primarySubscription();
                            $statusKey = $client->subscriptionStatus();
                            $status = [\App\Models\ClientProductSubscription::statusLabel($statusKey), \App\Models\ClientProductSubscription::statusBadge($statusKey)];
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
                                        <h3 class="text-md font-semibold text-slate-900">{{ $client->name }}</h3>
                                        @can('credentials.view')
                                        <p class="text-xs text-slate-500">{{ $client->db_host }}</p>
                                        @endcan
                                    </div>
                                </div>

                                <div class="text-xs text-slate-600 space-y-1">
                                    <p><strong>Start:</strong> {{ $subscription?->start_date?->toDateString() ?? 'N/A' }}</p>
                                    <p><strong>End:</strong> {{ $subscription?->end_date?->toDateString() ?? 'N/A' }}</p>
                                    <p><strong>Price:</strong> {{ \App\Support\Money::price($subscription?->price) }}{{ $subscription?->term === 'annual' ? '/yr' : '/mo' }}</p>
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
                            @if($search !== '')
                                No clients found matching <strong>{{ $search }}</strong>.
                            @else
                                No clients have been added yet.
                            @endif
                        </div>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
