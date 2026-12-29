{{-- One branch of a client. Data from BranchController::show. Payments need payments.view, the DB info tab
     credentials.edit, the database details on Info credentials.view; the forms check their own permissions. --}}
@use('App\Support\Money')
@use('App\Models\ClientProductSubscription')
<x-app-layout>
    @php
        $user = auth()->user();
        $tabs = [
            'info' => ['Info', null],
            'contacts' => ['Contacts', $branch->contacts->count()],
            'payments' => ['Payments', $branch->payments->count()],
            'subscription' => ['Subscription', null],
            'subscription-history' => ['Subscription history', $branch->subscriptionHistories->count()],
            'db' => ['DB info', null],
        ];
        if (! $user->can('payments.view')) unset($tabs['payments']);
        if (! $user->can('credentials.edit')) unset($tabs['db']);
        // The tab the address names (?tab=) or a redirect asked for (session), else Info.
        $tab = collect([request()->query('tab'), session('tab')])->first(fn ($name) => is_string($name) && isset($tabs[$name])) ?? 'info';

        $statusKey = $branch->subscriptionStatus();
        $statusText = ClientProductSubscription::statusLabel($statusKey);
        $subscription = $branch->primarySubscription();
        // Only an http(s) address becomes a link.
        $connectionUrl = $branch->link && in_array(strtolower((string) parse_url($branch->link, PHP_URL_SCHEME)), ['http', 'https'], true) ? $branch->link : null;

        // The client page's card, link, table-form and definition-list styles.
        $card = 'min-w-0 rounded-[10px] border border-black/[.08] bg-white px-4 py-4 sm:px-[18px]';
        $link = 'rounded-sm text-[13px] text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600';
        $danger = 'rounded-sm text-[13px] text-[#a32222] hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600';
        $input = 'block w-full rounded-lg border-black/[.14] text-sm text-gray-900 focus:border-blue-600 focus:ring-blue-600';
        $label = 'mb-1 block text-[13px] text-gray-600';
        $dl = 'mt-2.5 grid grid-cols-[max-content_minmax(0,1fr)] gap-x-4 gap-y-1.5 text-[13px]';
        $crumb = 'rounded-sm hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600';
        // Panels are focusable, so Tab reaches a panel that has no link or field of its own.
        $panelClass = 'rounded-[10px] focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:ring-offset-2';
        // For the contact and payment forms: refilled only for the form that was refused (its _form). A
        // tampered list (name[]=x) is no text to show. The same as on the client page.
        $oldFor = fn (string $form, string $key) => old('_form') === $form && is_scalar($v = old($key)) ? $v : null;
    @endphp

    <div x-data="branchPage(@js(array_keys($tabs)), @js($tab))"
         class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        {{-- Shown above the tabs, so the result of a form in any tab is seen. --}}
        <x-flash />

        <div>
            <nav aria-label="Breadcrumb" class="mb-1.5 text-[13px] text-gray-600">
                <a href="{{ route('clients.index') }}" class="{{ $crumb }}">Clients</a> /
                <a href="{{ route('clients.show', $client) }}" class="{{ $crumb }}">{{ $client->name }}</a> /
                <a href="{{ route('branches.index', $client) }}" class="{{ $crumb }}">Branches</a> /
                <span aria-current="page">{{ $branch->name }}</span>
            </nav>
            <div class="flex flex-wrap items-end gap-4">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h1 class="text-[22px] font-semibold tracking-tight">{{ $branch->name }}</h1>
                        <x-list.badge :status="$statusKey" :text="$statusText" />
                    </div>
                    <div class="mt-1 flex flex-wrap gap-x-3.5 gap-y-1 text-[13px] text-gray-600">
                        <span>Branch of <a href="{{ route('clients.show', $client) }}" class="{{ $link }}">{{ $client->name }}</a></span>
                        @if($branch->location)
                            <span class="inline-flex items-center gap-1"><x-heroicon-o-map-pin class="h-3.5 w-3.5" aria-hidden="true" />{{ $branch->location }}</span>
                        @endif
                    </div>
                </div>
                @can('clients.edit')
                    <div class="flex w-full flex-wrap gap-2 sm:ml-auto sm:w-auto">
                        <a href="{{ route('branches.edit', [$client, $branch]) }}" class="btn-secondary">Edit branch</a>
                    </div>
                @endcan
            </div>
        </div>

        {{-- On a narrow screen the row scrolls sideways, its right edge faded as a hint (as on the client page). --}}
        <div id="branch-tabs" role="tablist" aria-label="Branch sections" @keydown="onKey($event)"
             class="relative flex gap-0.5 overflow-x-auto shadow-[inset_0_-1px_0_rgba(11,11,11,.14)] [scrollbar-width:none] pr-6 scroll-pr-6 [mask-image:linear-gradient(to_right,#000_calc(100%-1.5rem),transparent)] has-[:focus-visible]:[mask-image:none]">
            @foreach($tabs as $key => [$text, $count])
                <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}"
                        aria-selected="{{ $tab === $key ? 'true' : 'false' }}" tabindex="{{ $tab === $key ? '0' : '-1' }}"
                        :aria-selected="(tab === @js($key)).toString()" :tabindex="tab === @js($key) ? 0 : -1" @click="open(@js($key))"
                        class="inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap border-b-2 border-transparent px-3 py-2.5 font-medium text-gray-600 hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-600 aria-selected:border-blue-600 aria-selected:text-blue-700">
                    {{ $text }}
                    @if($count !== null)
                        <span class="rounded-full bg-gray-100 px-[7px] text-xs font-normal tabular-nums text-gray-600">{{ $count }}</span>
                    @endif
                </button>
            @endforeach
        </div>

        <section id="panel-info" role="tabpanel" aria-labelledby="tab-info" tabindex="0" class="{{ $panelClass }}" @if($tab !== 'info') hidden @endif :hidden="tab !== 'info'">
            <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-2">
                <section class="{{ $card }}" aria-labelledby="branch-summary-heading">
                    <h2 id="branch-summary-heading" class="text-sm font-semibold">Subscription overview</h2>
                    <dl class="{{ $dl }}">
                        <dt class="text-gray-600">Plan</dt><dd>{{ $subscription?->plan?->name ?? 'N/A' }}</dd>
                        <dt class="text-gray-600">Price</dt><dd class="tabular-nums">{{ Money::price($subscription?->price) }}{{ $subscription?->term === 'annual' ? '/yr' : '/mo' }}</dd>
                        <dt class="text-gray-600">Discount</dt><dd class="tabular-nums">{{ $subscription?->discount_percent ?? 0 }}%</dd>
                        @can('payments.view')
                            <dt class="text-gray-600">Amount paid</dt><dd class="tabular-nums">{{ Money::paymentTotals($branch->payments) }}</dd>
                        @endcan
                        <dt class="text-gray-600">Status</dt><dd>{{ $statusText }}</dd>
                        <dt class="text-gray-600">Connection URL</dt>
                        <dd class="break-all">
                            @if($connectionUrl)
                                <a href="{{ $connectionUrl }}" target="_blank" rel="noopener noreferrer" class="{{ $link }}">{{ $connectionUrl }}</a>
                            @elseif($branch->link)
                                {{ $branch->link }}
                            @else
                                <span class="text-gray-600">No URL set</span>
                            @endif
                        </dd>
                    </dl>
                </section>

                <x-branch-db-summary :entity="$branch" type="branch" />
            </div>
        </section>

        <section id="panel-contacts" role="tabpanel" aria-labelledby="tab-contacts" tabindex="0" class="{{ $panelClass }}" @if($tab !== 'contacts') hidden @endif :hidden="tab !== 'contacts'">
            @include('branches.partials.branch-contacts', ['branch' => $branch, 'client' => $client])
        </section>

        @can('payments.view')
            <section id="panel-payments" role="tabpanel" aria-labelledby="tab-payments" tabindex="0" class="{{ $panelClass }}" @if($tab !== 'payments') hidden @endif :hidden="tab !== 'payments'">
                @include('branches.partials.branch-payments', ['branch' => $branch, 'client' => $client])
            </section>
        @endcan

        <section id="panel-subscription" role="tabpanel" aria-labelledby="tab-subscription" tabindex="0" class="{{ $panelClass }}" @if($tab !== 'subscription') hidden @endif :hidden="tab !== 'subscription'">
            @can('subscriptions.edit')
                <div class="grid max-w-[760px] grid-cols-1 gap-4">
                    <x-subscription-form :entity="$branch" :plans="$plans" :action="route('branches.subscription.update', $branch)" />
                </div>
            @else
                <p class="{{ $card }} text-[13px] text-gray-600">Your role can view this subscription but not change it.</p>
            @endcan
        </section>

        <section id="panel-subscription-history" role="tabpanel" aria-labelledby="tab-subscription-history" tabindex="0" class="{{ $panelClass }}" @if($tab !== 'subscription-history') hidden @endif :hidden="tab !== 'subscription-history'">
            @include('branches.subscription-history', ['branch' => $branch])
        </section>

        {{-- An edit form, so it needs credentials.edit. --}}
        @can('credentials.edit')
            <section id="panel-db" role="tabpanel" aria-labelledby="tab-db" tabindex="0" class="{{ $panelClass }}" @if($tab !== 'db') hidden @endif :hidden="tab !== 'db'">
                <section class="{{ $card }} max-w-xl" aria-labelledby="branch-db-heading">
                    <h2 id="branch-db-heading" class="text-sm font-semibold">Branch database credentials</h2>
                    <div class="mt-3">
                        @include('components.db-credentials-form', [
                            'entity' => $branch,
                            'dbAction' => route('branches.db.update', ['client' => $client->id, 'branch' => $branch->id]),
                            'dbPut' => true,
                        ])
                    </div>
                </section>
            </section>
        @endcan
    </div>

    <script>
        // Tabs: click, arrow keys, Home and End. The address keeps the open tab (?tab=), so a reload
        // opens the same tab again (the client page works the same way).
        document.addEventListener('alpine:init', () => {
            Alpine.data('branchPage', (tabs, initial) => ({
                tab: initial,
                init() {
                    this.remember();
                    this.$nextTick(() => this.reveal());
                },
                open(id) {
                    if (! tabs.includes(id)) return;
                    this.tab = id;
                    this.remember();
                    this.$nextTick(() => {
                        this.reveal();
                        document.getElementById('tab-' + id)?.focus();
                    });
                },
                onKey(event) {
                    const i = tabs.indexOf(this.tab);
                    const next = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: tabs.length - 1 }[event.key];
                    if (next === undefined) return;
                    event.preventDefault();
                    this.open(tabs[(next + tabs.length) % tabs.length]);
                },
                remember() {
                    const url = new URL(window.location.href);
                    if (url.searchParams.get('tab') === this.tab || (this.tab === 'info' && ! url.searchParams.has('tab'))) return;
                    url.searchParams.set('tab', this.tab);
                    history.replaceState(history.state, '', url);
                },
                // On a narrow screen the tab row scrolls sideways; keep the open tab in view.
                reveal() {
                    const button = document.getElementById('tab-' + this.tab);
                    const row = button.parentElement;
                    if (button.offsetLeft < row.scrollLeft) {
                        row.scrollLeft = button.offsetLeft - 16;
                    } else if (button.offsetLeft + button.offsetWidth > row.scrollLeft + row.clientWidth) {
                        row.scrollLeft = button.offsetLeft + button.offsetWidth - row.clientWidth + 16;
                    }
                },
            }));
        });
    </script>
</x-app-layout>
