{{-- Every license of the client and its branches, each with its change log; then price history and reminders. --}}
<div class="grid grid-cols-1 gap-4">
    <section class="{{ $card }}" aria-labelledby="licenses-heading">
        <div class="flex flex-wrap items-center gap-2">
            <h2 id="licenses-heading" class="text-sm font-semibold">Licenses</h2>
            @can('subscriptions.edit')
                <a href="{{ route('clients.licenses.create', $client) }}" class="btn-primary btn-sm ml-auto">@include('dashboard.icon', ['name' => 'plus', 'class' => 'h-3.5 w-3.5'])Add license</a>
            @endcan
        </div>
        <p class="mb-2 mt-0.5 text-[13px] text-gray-600">
            @can('subscriptions.edit')
                Renewals, plan changes, suspensions and endings are made on each license's page, with a reason.
            @else
                Your role can view these licenses but not change them.
            @endcan
        </p>
        @if($licenses['rows']->isEmpty())
            <p class="text-[13px] text-gray-600">No licenses yet.</p>
        @else
            <div class="{{ $tableWrap }}">
                <table class="{{ $table }}">
                    <thead>
                        <tr><th>Product</th><th>Covers</th><th>Term</th><th>Started</th><th>Ends</th><th class="!text-right">Price</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr>
                    </thead>
                    <tbody>
                        @foreach($licenses['rows'] as $license)
                            @php
                                $licenseStatus = $statuses[$license->calculated_status] ?? [ucfirst($license->calculated_status), 'off'];
                                $logs = $license->logs->take(10);
                                $licenseName = $license->product?->name . ($license->branch ? ', ' . $license->branch->name : '');
                            @endphp
                            <tr>
                                <td class="min-w-[180px]">
                                    <div>{{ $license->product?->name }}{{ $license->plan ? ' · ' . $license->plan->name : '' }}</div>
                                    @if($license->license_key)
                                        <div class="text-xs text-gray-600">Key {{ $license->license_key }}</div>
                                    @endif
                                    @if($license->notes)
                                        <div class="max-w-xs whitespace-normal text-xs text-gray-600">{{ $license->notes }}</div>
                                    @endif
                                    @if($logs->isNotEmpty())
                                        <details class="mt-0.5 text-xs">
                                            <summary class="cursor-pointer text-blue-700 hover:underline">History ({{ $license->logs->count() }})</summary>
                                            <ul class="mt-1.5 space-y-1 pl-3.5 text-gray-600 [list-style:disc]">
                                                @foreach($logs as $log)
                                                    <li class="whitespace-normal">
                                                        {{ $day($log->created_at) }} · {{ ucfirst(str_replace('_', ' ', $log->action)) }}{{ $log->note ? ' · ' . $log->note : '' }}{{ $log->user ? ' · ' . $log->user->name : '' }}
                                                    </li>
                                                @endforeach
                                            </ul>
                                            @if($license->logs->count() > $logs->count())
                                                <p class="mt-1 text-gray-600">Latest {{ $logs->count() }} shown.</p>
                                            @endif
                                        </details>
                                    @endif
                                </td>
                                <td>{{ $license->branch?->name ?? 'Whole client' }}</td>
                                <td>{{ $terms[$license->term] ?? ($license->term ? ucfirst($license->term) : '—') }}</td>
                                <td class="whitespace-nowrap">{{ $date($license->start_date) }}</td>
                                <td class="whitespace-nowrap">{{ $date($license->end_date) }}</td>
                                <td class="whitespace-nowrap text-right tabular-nums">
                                    {{ number_format((float) $license->price, 2) }}{{ $perTerm[$license->term] ?? '' }}
                                    @if((float) $license->discount_percent > 0)
                                        <div class="text-xs text-gray-600">{{ rtrim(rtrim(number_format((float) $license->discount_percent, 2), '0'), '.') }}% off</div>
                                    @endif
                                </td>
                                <td>@include('dashboard.badge', ['tone' => $licenseStatus[1], 'text' => $licenseStatus[0]])</td>
                                <td class="whitespace-nowrap text-right">
                                    @can('subscriptions.edit')
                                        <span class="inline-flex items-center gap-2.5">
                                            @if(in_array($license->calculated_status, ['active', 'expiring', 'expired'], true))
                                                <a href="{{ route('licenses.edit', $license) }}" class="{{ $link }}">Renew<span class="sr-only">: {{ $licenseName }}</span></a>
                                            @endif
                                            <a href="{{ route('licenses.edit', $license) }}" class="{{ $link }}">Open<span class="sr-only">: {{ $licenseName }}</span></a>
                                            <form method="POST" action="{{ route('licenses.destroy', $license) }}" onsubmit="return confirm('Delete this license?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="rounded-sm text-[13px] text-[#a32222] hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">Delete<span class="sr-only">: {{ $licenseName }}</span></button>
                                            </form>
                                        </span>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @include('clients.subscription-history', ['client' => $client])
</div>
