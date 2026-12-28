<x-app-layout>
    @php
        $subscription = $client->primarySubscription();
        $statusKey = $client->subscriptionStatus();
        $status = \App\Models\ClientProductSubscription::statusLabel($statusKey);
        $badge = \App\Models\ClientProductSubscription::statusBadge($statusKey);
    @endphp

    <div class="flex min-h-screen bg-slate-50">
        @include('layouts.sidebar')

        <div class="flex-1 min-w-0 p-6 lg:p-8 space-y-6">
            <section class="rounded-3xl bg-gradient-to-r from-indigo-600 via-blue-600 to-cyan-500 text-white shadow-xl px-6 py-7">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
                    <div>
                        <p class="text-sm text-blue-100 mb-2">Client Overview</p>
                        <h1 class="text-3xl font-bold tracking-tight">{{ $client->name }}</h1>
                        <p class="mt-2 text-sm text-blue-100 max-w-2xl">
                            {{ $client->location ?? 'No location set' }}
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-3">
                        <span class="inline-flex items-center rounded-full px-3 py-1 text-sm font-semibold {{ $badge }} bg-white/90">
                            {{ $status }}
                        </span>
                        <a href="{{ route('clients.timeline', $client) }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">
                            Timeline
                        </a>
                        @can('clients.edit')
                        <a href="{{ route('clients.edit', $client) }}" class="btn-secondary !bg-white !text-indigo-700 hover:!bg-slate-100">
                            Edit Client
                        </a>
                        @endcan
                    </div>
                </div>
            </section>

            <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
                    <p class="text-sm text-slate-500">Subscription Plan</p>
                    <h3 class="mt-2 text-lg font-bold text-slate-900">
                        {{ $subscription?->plan?->name ?? 'N/A' }}
                    </h3>
                    <p class="mt-2 text-xs text-slate-400">Current assigned plan</p>
                </div>

                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
                    <p class="text-sm text-slate-500">Branches</p>
                    <h3 class="mt-2 text-3xl font-bold text-slate-900">{{ $client->branches->count() }}</h3>
                    <p class="mt-2 text-xs text-slate-400">Connected branch records</p>
                </div>

                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
                    <p class="text-sm text-slate-500">Contacts</p>
                    <h3 class="mt-2 text-3xl font-bold text-slate-900">{{ $client->contacts->count() }}</h3>
                    <p class="mt-2 text-xs text-slate-400">Saved contact entries</p>
                </div>

                @can('payments.view')
                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
                    <p class="text-sm text-slate-500">Payments Total</p>
                    <h3 class="mt-2 text-3xl font-bold text-slate-900">{{ \App\Support\Money::paymentTotals($client->payments) }}</h3>
                    <p class="mt-2 text-xs text-slate-400">All recorded payments</p>
                </div>
                @endcan
            </section>

            <section class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden lg:flex">
                <nav class="w-full lg:w-64 bg-slate-50 border-b lg:border-b-0 lg:border-r border-slate-200 p-4 space-y-2">
                    @php
                        $tabs = [
                            'info' => 'Overview',
                            'product-licenses' => 'Product Licenses',
                            'branches' => 'Branches',
                            'contacts' => 'Contacts',
                            'payments' => 'Payments',
                            'commercial' => 'Contracts',
                            'comments' => 'Comments',
                            'subscription' => 'Subscription',
                            'subscription-history' => 'Sub History',
                            'db' => 'DB Info'
                        ];

                        if (! auth()->user()->can('payments.view')) {
                            unset($tabs['payments']);
                        }
                        if (! auth()->user()->can('credentials.view')) {
                            unset($tabs['db']);
                        }
                        if (! auth()->user()->can('commercial.view')) {
                            unset($tabs['commercial']);
                        }
                    @endphp

                    @foreach($tabs as $key => $label)
                        <button
                            data-tab="{{ $key }}"
                            class="tab-btn w-full text-left px-4 py-2.5 rounded-xl text-sm font-medium text-slate-600 hover:bg-indigo-50 hover:text-indigo-700 transition"
                        >
                            {{ $label }}
                        </button>
                    @endforeach
                </nav>

                <div class="flex-1 p-6 space-y-8 min-h-[500px]">
                    <div class="relative h-[500px] overflow-y-auto">
                        <div class="absolute inset-0 overflow-y-auto px-1">

                            <div id="info" class="tab-content hidden space-y-6 min-h-[300px]">
                                <h4 class="text-xl font-semibold text-slate-900">Client Information Summary</h4>

                                <x-db-summary :entity="$client" type="client" />

                                <div class="bg-slate-50 border border-slate-200 p-5 rounded-2xl text-sm text-slate-700">
                                    <h5 class="text-base font-semibold mb-3 text-slate-900">Subscription Overview</h5>
                                    <ul class="list-disc pl-5 space-y-1">
                                        <li><strong>Plan:</strong> {{ $subscription?->plan?->name ?? 'N/A' }}</li>
                                        <li><strong>Price:</strong> {{ \App\Support\Money::price($subscription?->price) }}{{ $subscription?->term === 'annual' ? '/yr' : '/mo' }}</li>
                                        <li><strong>Discount:</strong> {{ $subscription?->discount_percent ?? 0 }}%</li>
                                        @can('payments.view')
                                        <li><strong>Amount Paid:</strong> {{ \App\Support\Money::paymentTotals($client->payments) }}</li>
                                        @endcan
                                        <li><strong>Status:</strong> {{ $status }}</li>
                                    </ul>
                                </div>
                            </div>

                            @can('commercial.view')
                            <div id="commercial" class="tab-content hidden space-y-6 min-h-[300px]">
                                @include('clients.partials.commercial', ['client' => $client])
                            </div>
                            @endcan

                            <div id="product-licenses" class="tab-content hidden space-y-6 min-h-[300px]">
                                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                                    <div>
                                        <h4 class="text-xl font-semibold text-slate-900">Product Licenses</h4>
                                        <p class="text-sm text-slate-500">Products currently assigned to this client.</p>
                                    </div>

                                    @can('subscriptions.edit')
                                    <a href="{{ route('clients.licenses.create', $client) }}" class="btn-primary">
                                        + Add License
                                    </a>
                                    @endcan
                                </div>

                                @if(session('success'))
                                    <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">
                                        {{ session('success') }}
                                    </div>
                                @endif

                                <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
                                    @forelse($client->productSubscriptions as $license)
                                        @php
                                            $licenseBadge = match($license->calculated_status) {
                                                'active' => 'bg-emerald-100 text-emerald-700',
                                                'expiring' => 'bg-amber-100 text-amber-700',
                                                'expired' => 'bg-rose-100 text-rose-700',
                                                'suspended' => 'bg-blue-100 text-blue-700',
                                                default => 'bg-slate-100 text-slate-700',
                                            };

                                            $statusLabel = ucfirst($license->calculated_status);
                                        @endphp

                                        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 space-y-4">
                                            <div class="flex items-start justify-between gap-3">
                                                <div>
                                                    <h5 class="text-lg font-semibold text-slate-900">{{ $license->product->name }}{{ $license->plan ? ' · ' . $license->plan->name : '' }}</h5>
                                                    <p class="text-xs text-slate-500">{{ $license->branch ? 'Branch: ' . $license->branch->name : 'Whole client' }} · {{ $license->license_key ?: 'No license key' }}</p>
                                                </div>

                                                <span class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $licenseBadge }}">
                                                    {{ $statusLabel }}
                                                </span>
                                            </div>

                                            <div class="grid grid-cols-2 gap-4 text-sm">
                                                <div>
                                                    <p class="text-slate-500">Start Date</p>
                                                    <p class="font-medium text-slate-900">{{ $license->start_date?->format('Y-m-d') ?? 'N/A' }}</p>
                                                </div>
                                                <div>
                                                    <p class="text-slate-500">End Date</p>
                                                    <p class="font-medium text-slate-900">{{ $license->end_date?->format('Y-m-d') ?? 'N/A' }}</p>
                                                </div>
                                                <div>
                                                    <p class="text-slate-500">Price</p>
                                                    <p class="font-medium text-slate-900">{{ \App\Support\Money::price($license->price) }}</p>
                                                </div>
                                                <div>
                                                    <p class="text-slate-500">Status</p>
                                                    <p class="font-medium text-slate-900">{{ $statusLabel }}</p>
                                                </div>
                                            </div>

                                            @if($license->notes)
                                                <div class="rounded-xl bg-slate-50 border border-slate-200 p-3">
                                                    <p class="text-xs font-medium text-slate-500 mb-1">Notes</p>
                                                    <p class="text-sm text-slate-700">{{ $license->notes }}</p>
                                                </div>
                                            @endif

                                            @if($license->logs->count())
                                                <div class="rounded-xl bg-slate-50 border border-slate-200 p-3 space-y-2">
                                                    <p class="text-xs font-medium text-slate-500">Activity Log</p>

                                                    <div class="space-y-2 max-h-48 overflow-y-auto pr-1">
                                                        @foreach($license->logs->take(10) as $log)

                                                            @php
                                                                $badge = match($log->action) {
                                                                    'created' => 'bg-emerald-100 text-emerald-700',
                                                                    'edited' => 'bg-amber-100 text-amber-700',
                                                                    'deleted' => 'bg-rose-100 text-rose-700',
                                                                    'renewed' => 'bg-indigo-100 text-indigo-700',
                                                                    'suspended' => 'bg-blue-100 text-blue-700',
                                                                    default => 'bg-slate-100 text-slate-700',
                                                                };

                                                                $lines = array_filter(
                                                                    array_map('trim', preg_split('/\.\s+/', (string) $log->note))
                                                                );
                                                            @endphp

                                                            <div class="rounded-lg bg-white border border-slate-200 px-3 py-3 space-y-2">

                                                                <div class="flex items-center justify-between gap-3">

                                                                    <div class="flex items-center gap-2 flex-wrap">

                                                                        <span class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $badge }}">
                                                                            {{ ucfirst($log->action) }}
                                                                        </span>

                                                                        @if($log->user)
                                                                            <span class="text-xs text-slate-500">
                                                                                by {{ $log->user->name }}
                                                                            </span>
                                                                        @endif

                                                                    </div>

                                                                    <p class="text-[11px] text-slate-400 whitespace-nowrap">
                                                                        {{ $log->created_at?->format('Y-m-d h:i A') }}
                                                                    </p>

                                                                </div>

                                                                @if(count($lines))

                                                                    <div class="text-sm text-slate-700 space-y-1">

                                                                        @foreach($lines as $line)
                                                                            <p>• {{ rtrim($line, '.') }}</p>
                                                                        @endforeach

                                                                    </div>

                                                                @else

                                                                    <p class="text-sm text-slate-500">
                                                                        No change details recorded.
                                                                    </p>

                                                                @endif

                                                            </div>

                                                        @endforeach
                                                    </div>
                                                </div>
                                            @endif

                                            <div class="flex justify-end gap-2 pt-2">
                                                @can('subscriptions.edit')
                                                <a href="{{ route('licenses.edit', $license) }}" class="btn-primary btn-sm">
                                                    Edit
                                                </a>
                                                @endcan

                                                @can('subscriptions.edit')
                                                <form method="POST" action="{{ route('licenses.destroy', $license) }}" onsubmit="return confirm('Delete this license?')">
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
                                        <div class="xl:col-span-2 rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-8 text-center text-slate-500">
                                            No product licenses assigned to this client yet.
                                        </div>
                                    @endforelse
                                </div>
                            </div>

                            <div id="branches" class="tab-content hidden space-y-6 min-h-[300px]">
                                <div class="flex justify-between items-center">
                                    <h4 class="text-xl font-semibold text-slate-900">Branches</h4>
                                    @can('clients.edit')
                                    <button onclick="toggle('branch-form')" class="btn-primary">
                                        + Add Branch
                                    </button>
                                    @endcan
                                </div>

                                @can('clients.edit')

                                <form id="branch-form" method="POST" action="{{ route('branches.store', $client) }}" class="hidden bg-slate-50 border border-slate-200 rounded-2xl p-4 grid grid-cols-1 md:grid-cols-2 gap-4 items-end">
                                    @csrf
                                    <input name="name" type="text" placeholder="Branch Name" class="input" required>
                                    <input name="location" type="text" placeholder="Location" class="input" required>
                                    <div class="md:col-span-2 flex justify-end gap-3 mt-2">
                                        <button type="submit" class="btn-primary">Save Branch</button>
                                    </div>
                                </form>
                                @endcan

                                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                                    @forelse($client->branches as $branch)
                                        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 hover:shadow-md transition">
                                            <a href="{{ route('branches.show', [$client, $branch]) }}" class="block p-5 space-y-3">
                                                <div class="flex items-center space-x-3">
                                                    <div class="h-10 w-10 rounded-full bg-indigo-100 flex items-center justify-center text-sm font-bold text-indigo-700">
                                                        {{ strtoupper(substr($branch->name, 0, 1)) }}
                                                    </div>
                                                    <div>
                                                        <h3 class="text-md font-semibold text-slate-900">{{ $branch->name }}</h3>
                                                        <p class="text-xs text-slate-500">{{ $branch->location ?? 'No location' }}</p>
                                                    </div>
                                                </div>

                                                <div class="text-xs text-slate-600 space-y-1">
                                                    @php $branchSubscription = $branch->primarySubscription(); @endphp
                                                    <p><strong>Start:</strong> {{ $branchSubscription?->start_date?->toDateString() ?? 'N/A' }}</p>
                                                    <p><strong>End:</strong> {{ $branchSubscription?->end_date?->toDateString() ?? 'N/A' }}</p>
                                                    <p><strong>Price:</strong> {{ \App\Support\Money::price($branchSubscription?->price) }}{{ $branchSubscription?->term === 'annual' ? '/yr' : '/mo' }}</p>
                                                </div>

                                                @php
                                                    $branchStatusKey = $branch->subscriptionStatus();
                                                    $branchStatus = [\App\Models\ClientProductSubscription::statusLabel($branchStatusKey), \App\Models\ClientProductSubscription::statusBadge($branchStatusKey)];
                                                @endphp

                                                <span class="inline-block px-2.5 py-1 text-[11px] font-semibold rounded-full {{ $branchStatus[1] }}">
                                                    {{ $branchStatus[0] }}
                                                </span>
                                            </a>

                                            <div class="flex justify-end gap-2 p-4 bg-slate-50 rounded-b-2xl border-t border-slate-100">
                                                @can('clients.edit')
                                                <a href="{{ route('branches.edit', [$client, $branch]) }}" class="btn-primary btn-sm">
                                                    Edit
                                                </a>
                                                @endcan
                                                @can('clients.delete')
                                                <form action="{{ route('branches.destroy', [$client, $branch]) }}" method="POST" onsubmit="return confirm('Are you sure?')">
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
                                        <p class="text-slate-500 italic">No branches found.</p>
                                    @endforelse
                                </div>
                            </div>

                            @can('payments.view')
                            <div id="payments" class="tab-content hidden space-y-6 min-h-[300px]">
                                <div class="flex justify-between items-center">
                                    <h4 class="text-xl font-semibold text-slate-900">Client Payments</h4>
                                    @can('payments.edit')
                                    <button onclick="toggle('payment-form')" class="btn-success">+ Add Payment</button>
                                    @endcan
                                </div>

                                @can('payments.edit')
                                <form id="payment-form" method="POST" action="{{ route('clients.payments.store', $client) }}" enctype="multipart/form-data" class="hidden bg-slate-50 border border-slate-200 rounded-2xl p-4 grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                                    @csrf
                                    <input name="amount" type="number" step="0.01" placeholder="Amount" class="input" required>
                                    <input name="paid_at" type="date" value="{{ now()->toDateString() }}" class="input" required>
                                    <select name="method" class="input">
                                        <option value="cash">Cash</option>
                                        <option value="bank">Bank</option>
                                        <option value="online">Online</option>
                                    </select>
                                    <input name="reference" type="text" maxlength="100" placeholder="Transaction ref." class="input">
                                    <input name="invoice_reference" type="text" maxlength="100" placeholder="Invoice ref." class="input">
                                    <label class="text-xs text-slate-500">Invoice scan (optional)
                                        <input name="invoice_scan" type="file" accept=".pdf,.jpg,.jpeg,.png" class="mt-1 block w-full text-sm">
                                    </label>
                                    @can('commercial.view')
                                    <select name="contract_id" class="input" aria-label="Contract">
                                        <option value="">No contract</option>
                                        @foreach($client->contracts as $contract)
                                            <option value="{{ $contract->id }}">{{ $contract->number }} ({{ $contract->statusLabel() }})</option>
                                        @endforeach
                                    </select>
                                    @endcan

                                    <button type="submit" class="btn-primary">Save Payment</button>
                                </form>
                                @endcan

                                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-4">
                                    @forelse($client->payments as $payment)
                                        <div class="text-sm text-slate-600 border-b border-slate-100 py-3 flex justify-between">
                                            <span>
                                                {{ $payment->paid_at?->format('Y-m-d') }} — <strong>{{ \App\Support\Money::format($payment->amount, $payment->contract?->currency ?? \App\Support\Settings::currency()) }}</strong>{{ $payment->method ? ' (' . ucfirst($payment->method) . ')' : '' }}
                                                @if($payment->contract)
                                                    <span class="text-xs text-slate-500 ml-2">· {{ $payment->contract->number }}</span>
                                                @endif
                                                @if($payment->invoice_reference)
                                                    <span class="text-xs text-slate-500 ml-2">· Inv. {{ $payment->invoice_reference }}</span>
                                                @endif
                                                @foreach($payment->attachments as $scan)
                                                    <a href="{{ route('attachments.download', $scan) }}" class="text-xs text-indigo-700 hover:underline ml-2">· Scan</a>
                                                @endforeach
                                                @if($payment->branch)
                                                    <span class="text-xs italic text-indigo-600 ml-2">→ {{ $payment->branch->name }}</span>
                                                @endif
                                            </span>
                                            <span class="flex items-start gap-3">
                                                @if(!empty($payment->frequency))
                                                    <span class="text-xs text-slate-500 italic">{{ ucfirst($payment->frequency) }}</span>
                                                @endif
                                                @include('payments.manage')
                                            </span>
                                        </div>
                                    @empty
                                        <p class="text-sm text-slate-400">No payments found for this client.</p>
                                    @endforelse
                                </div>
                            </div>
                            @endcan

                            <div id="contacts" class="tab-content hidden space-y-6 min-h-[300px]">
                                <div class="flex justify-between items-center">
                                    <h4 class="text-xl font-semibold text-slate-900">Contacts Directory</h4>
                                    @can('clients.edit')
                                    <button onclick="toggle('contact-form')" class="btn-primary">+ Add Contact</button>
                                    @endcan
                                </div>

                                @can('clients.edit')

                                <form id="contact-form" class="hidden bg-slate-50 border border-slate-200 rounded-2xl p-4 grid grid-cols-1 md:grid-cols-4 gap-4 items-end"
                                    method="POST" action="{{ route('clients.contacts.store', $client) }}">
                                    @csrf
                                    <input name="name" type="text" placeholder="Name" class="input" required />
                                    <input name="email" type="email" placeholder="Email" class="input" />
                                    <input name="phone" type="tel" placeholder="Phone" class="input" />
                                    <input name="location" type="text" placeholder="Location" class="input" />
                                    <div>
                                        <button type="submit" class="btn-primary w-full">Save</button>
                                    </div>
                                </form>
                                @endcan

                                <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                                    @foreach($client->contacts as $c)
                                        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-4 space-y-3">
                                            <h4 class="font-semibold text-slate-900">{{ $c->name }}</h4>
                                            <p class="text-sm text-slate-600">{{ $c->email }}</p>
                                            <p class="text-sm text-slate-600">{{ $c->phone }}</p>
                                            <p class="text-xs text-slate-500 italic">{{ $c->location }}</p>

                                            <div class="flex flex-wrap gap-2 text-xs">
                                                <a href="tel:{{ $c->phone }}" class="btn-secondary btn-sm">Call</a>
                                                <a href="mailto:{{ $c->email }}" class="btn-secondary btn-sm">Email</a>
                                                <button onclick="navigator.share && navigator.share({ title: '{{ $c->name }}', text: 'Contact info:', url: window.location.href })" class="btn-secondary btn-sm">Share</button>
                                                @can('clients.edit')
                                                <button onclick="toggle('contact-{{ $c->id }}')" class="btn-secondary btn-sm">Edit</button>
                                                <form method="POST" action="{{ route('contacts.destroy', $c) }}" class="inline">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button onclick="return confirm('Delete this contact?')" class="btn-danger btn-sm">Delete</button>
                                                </form>
                                                @endcan
                                            </div>

                                            @can('clients.edit')

                                            <form id="contact-{{ $c->id }}" class="hidden mt-4 bg-slate-50 p-3 rounded-xl border border-slate-200" method="POST" action="{{ route('contacts.update', $c) }}">
                                                @csrf
                                                @method('PUT')
                                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                                    <input name="name" value="{{ $c->name }}" class="input" required />
                                                    <input name="email" value="{{ $c->email }}" class="input" />
                                                    <input name="phone" value="{{ $c->phone }}" class="input" />
                                                    <input name="location" value="{{ $c->location }}" class="input" />
                                                </div>
                                                <div class="flex justify-end mt-3 gap-2">
                                                    <button type="submit" class="btn-primary btn-sm">Save</button>
                                                    <button type="button" onclick="toggle('contact-{{ $c->id }}')" class="btn-secondary btn-sm">Cancel</button>
                                                </div>
                                            </form>
                                            @endcan
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            <div id="comments" class="tab-content hidden space-y-6 min-h-[300px]">
                                <h4 class="text-xl font-semibold text-slate-900">Comments</h4>

                                @can('clients.edit')
                                <form method="POST" action="{{ route('clients.notes.store', $client) }}?tab=comments" class="space-y-3">
                                    @csrf
                                    <textarea name="note" rows="2" placeholder="Write a comment..." class="input w-full"></textarea>
                                    <div class="flex justify-end">
                                        <button type="submit" class="btn-primary">Add Comment</button>
                                    </div>
                                </form>
                                @endcan

                                <div class="space-y-4">
                                    @foreach($client->notes()->latest()->with('user')->get() as $n)
                                        <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-4 space-y-2">
                                            <div class="flex items-center justify-between">
                                                <div class="flex items-center gap-3">
                                                    <img
                                                        src="{{ $n->user?->avatar_url ?? 'https://ui-avatars.com/api/?name=' . urlencode($n->user?->name ?? 'Guest') }}"
                                                        class="h-8 w-8 rounded-full"
                                                        alt="User avatar"
                                                    >
                                                    <div>
                                                        <p class="font-semibold text-sm">{{ $n->user?->name ?? 'Guest' }}</p>
                                                        <p class="text-xs text-slate-400">{{ $n->created_at->diffForHumans() }}</p>
                                                    </div>
                                                </div>
                                                @can('clients.edit')
                                                <button onclick="toggle('edit-note-{{ $n->id }}')" class="btn-secondary btn-sm">Edit</button>
                                                @endcan
                                            </div>

                                            <p class="text-sm text-slate-700">{{ $n->note }}</p>

                                            @can('clients.edit')
                                            <form id="edit-note-{{ $n->id }}" class="hidden mt-2 space-y-2" method="POST" action="{{ route('notes.update', $n) }}?tab=comments">
                                                @csrf
                                                @method('PUT')
                                                <textarea name="note" rows="2" class="input w-full">{{ $n->note }}</textarea>
                                                <div class="flex justify-end gap-2">
                                                    <button type="submit" class="btn-primary btn-sm">Save</button>
                                                    <button type="button" onclick="toggle('edit-note-{{ $n->id }}')" class="btn-secondary btn-sm">Cancel</button>
                                                </div>
                                            </form>
                                            @endcan
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            <div id="subscription" class="tab-content hidden space-y-6 min-h-[300px]">
                                <h4 class="text-xl font-semibold text-slate-900">Client Subscription</h4>

                                @can('subscriptions.edit')
                                <x-subscription-form
                                    :entity="$client"
                                    :plans="$plans"
                                    :action="route('subscriptions.update', ['type' => 'client', 'id' => $client->id])"
                                />
                                @else
                                <p class="text-sm text-slate-500">Your role can view this subscription but not change it.</p>
                                @endcan
                            </div>

                            @can('credentials.view')
                            <div id="db" class="tab-content hidden space-y-6 min-h-[300px]">
                                <h4 class="text-xl font-semibold text-slate-900">Database Credentials</h4>
                                @can('credentials.edit')
                                    @include('components.db-credentials-form', ['entity' => $client])
                                @else
                                    <p class="text-sm text-slate-500">You can view these details on the Overview tab but not change them.</p>
                                @endcan
                            </div>
                            @endcan

                            <div id="subscription-history" class="tab-content hidden min-h-[300px] space-y-6">
                                <h4 class="text-xl font-semibold text-slate-900">Subscription Price History</h4>
                                @include('clients.subscription-history', ['client' => $client])
                            </div>

                        </div>
                    </div>
                </div>
            </section>
        </div>
    </div>

    <style>
        .tab-btn.active {
            background-color: rgb(79 70 229);
            color: white;
            box-shadow: 0 4px 14px rgba(79, 70, 229, 0.18);
        }

        .input {
            width: 100%;
            padding: 0.625rem 0.875rem;
            border: 1px solid rgb(203 213 225);
            border-radius: 0.875rem;
            background: white;
            font-size: 0.875rem;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        }

        .input:focus {
            outline: none;
            border-color: rgb(99 102 241);
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.18);
        }
    </style>

    <script>
        function getQueryParam(key) {
            return new URLSearchParams(window.location.search).get(key);
        }

        const buttons = document.querySelectorAll('.tab-btn');
        const contents = document.querySelectorAll('.tab-content');
        const sessionTab = @json(session('tab'));

        function activateTab(tabKey) {
            buttons.forEach(b => {
                const isActive = b.dataset.tab === tabKey;
                b.classList.toggle('active', isActive);
            });

            contents.forEach(c => {
                c.classList.toggle('hidden', c.id !== tabKey);
            });
        }

        const defaultTab = getQueryParam('tab') || sessionTab || buttons[0]?.dataset.tab;

        if (defaultTab) {
            activateTab(defaultTab);
        }

        buttons.forEach(btn => {
            btn.addEventListener('click', () => {
                const tab = btn.dataset.tab;
                activateTab(tab);

                const url = new URL(window.location);
                url.searchParams.set('tab', tab);
                history.replaceState(null, '', url);
            });
        });

        function toggle(id) {
            const el = document.getElementById(id);
            if (el) el.classList.toggle('hidden');
        }

        window.toggle = toggle;
    </script>
</x-app-layout>
