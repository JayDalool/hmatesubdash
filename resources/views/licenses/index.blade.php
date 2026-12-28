<x-app-layout>
    <div class="flex min-h-screen bg-slate-50">
        @include('layouts.sidebar')

        <div class="flex-1 min-w-0 p-6 lg:p-8 space-y-6">
            <section class="rounded-3xl bg-gradient-to-r from-indigo-600 via-blue-600 to-cyan-500 text-white shadow-xl px-6 py-7">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
                    <div>
                        <p class="text-sm text-blue-100 mb-2">License Management</p>
                        <h1 class="text-3xl font-bold tracking-tight">Client Licenses</h1>
                        <p class="mt-2 text-sm text-blue-100 max-w-2xl">
                            Track products assigned to clients and monitor license expiry.
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        @can('subscriptions.edit')
                        <a href="{{ route('licenses.create') }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">
                            + Add License
                        </a>
                        @endcan
                    </div>
                </div>
            </section>

            @if(session('success'))
                <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">
                    {{ session('success') }}
                </div>
            @endif

            <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-4">
                <form method="GET" action="{{ route('licenses.index') }}" class="flex flex-col sm:flex-row gap-2">
                    <input
                        type="text"
                        name="q"
                        value="{{ $search ?? '' }}"
                        placeholder="Search by client, product, or license key..."
                        class="w-full sm:w-80 rounded-xl border border-slate-300 px-4 py-2.5 text-sm shadow-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500"
                    >
                    <button type="submit" class="btn-primary btn-sm">Search</button>

                    @if(!empty($search))
                        <a href="{{ route('licenses.index') }}" class="btn-ghost btn-sm">Reset</a>
                    @endif
                </form>
            </section>

            <section class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 border-b border-slate-200">
                            <tr class="text-slate-600">
                                <th class="text-left px-6 py-4 font-semibold">Client</th>
                                <th class="text-left px-6 py-4 font-semibold">Product</th>
                                <th class="text-left px-6 py-4 font-semibold">License Key</th>
                                <th class="text-left px-6 py-4 font-semibold">Start</th>
                                <th class="text-left px-6 py-4 font-semibold">End</th>
                                <th class="text-left px-6 py-4 font-semibold">Status</th>
                                <th class="text-left px-6 py-4 font-semibold">Price</th>
                                <th class="text-right px-6 py-4 font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($subscriptions as $license)
                                @php
                                    $badge = match($license->calculated_status) {
                                        'active' => 'bg-emerald-100 text-emerald-700',
                                        'expiring' => 'bg-amber-100 text-amber-700',
                                        'expired' => 'bg-rose-100 text-rose-700',
                                        'suspended' => 'bg-blue-100 text-blue-700',
                                        default => 'bg-slate-100 text-slate-700',
                                    };
                                @endphp

                                <tr class="border-b border-slate-100">
                                    <td class="px-6 py-4 font-medium text-slate-900">{{ $license->client->name }}{{ $license->branch ? ' · ' . $license->branch->name : '' }}</td>
                                    <td class="px-6 py-4 text-slate-700">{{ $license->product->name }}{{ $license->plan ? ' · ' . $license->plan->name : '' }}</td>
                                    <td class="px-6 py-4 text-slate-600">{{ $license->license_key ?: '—' }}</td>
                                    <td class="px-6 py-4 text-slate-600">{{ $license->start_date?->format('Y-m-d') ?? '—' }}</td>
                                    <td class="px-6 py-4 text-slate-600">{{ $license->end_date?->format('Y-m-d') ?? '—' }}</td>
                                    <td class="px-6 py-4">
                                        <span class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $badge }}">
                                            {{ ucfirst($license->calculated_status) }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-slate-600">${{ number_format((float) $license->price, 2) }}</td>
                                    <td class="px-6 py-4">
                                        <div class="flex justify-end gap-2">
                                            @can('subscriptions.edit')
                                            <a href="{{ route('licenses.edit', $license) }}" class="btn-primary btn-sm">Edit</a>
                                            @endcan

                                            @can('subscriptions.edit')
                                            <form method="POST" action="{{ route('licenses.destroy', $license) }}" onsubmit="return confirm('Delete this license?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn-danger btn-sm">Delete</button>
                                            </form>
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="px-6 py-10 text-center text-slate-500">
                                        No licenses found yet.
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
