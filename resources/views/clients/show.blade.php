{{-- One client. Data from App\Support\ClientPage: each block exists only when the user may see that area. --}}
@use('App\Support\Money')
@use('App\Support\ClientPage')
<x-app-layout>
    @php
        $user = auth()->user();
        $tabs = $page['tabs'];
        $licenses = $page['licenses'];

        // The dashboard's status colours: the dot, the text on a wash, the wash.
        $tones = [
            'good' => ['dot' => 'bg-[#0aac23]', 'text' => 'text-[#006c10]', 'wash' => 'bg-[#e7f6ea]'],
            'warning' => ['dot' => 'bg-[#fbb315]', 'text' => 'text-[#7a5200]', 'wash' => 'bg-[#fff5dc]'],
            'serious' => ['dot' => 'bg-[#f18a59]', 'text' => 'text-[#9a4416]', 'wash' => 'bg-[#fdeee6]'],
            'critical' => ['dot' => 'bg-[#dc3c3d]', 'text' => 'text-[#a32222]', 'wash' => 'bg-[#fdecec]'],
            'suspended' => ['dot' => 'bg-[#6b7a90]', 'text' => 'text-[#3d4b5e]', 'wash' => 'bg-[#eef1f5]'],
            'off' => ['dot' => 'bg-[#a3a3a3]', 'text' => 'text-[#555]', 'wash' => 'bg-[#f1f1f1]'],
            'info' => ['dot' => 'bg-blue-600', 'text' => 'text-blue-700', 'wash' => 'bg-blue-50'],
        ];
        $statuses = [
            'active' => ['Active', 'good'], 'expiring' => ['Expiring', 'warning'], 'expired' => ['Expired', 'critical'],
            'suspended' => ['Suspended', 'suspended'], 'cancelled' => ['Cancelled', 'off'], 'terminated' => ['Terminated', 'off'],
            'none' => ['No subscription', 'off'],
        ];
        $healthTone = ['ok' => 'good', 'failed' => 'serious', 'outdated' => 'warning', 'not_configured' => 'off', 'unknown' => 'suspended'];
        $healthIcon = ['ok' => 'check', 'failed' => 'alert', 'outdated' => 'clock', 'not_configured' => 'stop', 'unknown' => 'clock'];
        $terms = ['monthly' => 'Monthly', 'annual' => 'Annual'];
        $perTerm = ['monthly' => ' / mo', 'annual' => ' / yr'];

        $card = 'min-w-0 rounded-[10px] border border-black/[.08] bg-white px-4 py-4 sm:px-[18px]';
        $link = 'rounded-sm text-[13px] text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600';
        $flag = fn (string $tone) => 'inline-flex items-center gap-1 font-medium ' . $tones[$tone]['text'];
        $tile = 'block min-w-0 rounded-[10px] border border-black/[.08] bg-white px-3 py-2.5 text-left sm:px-3.5 sm:py-3 hover:border-black/[.14] hover:shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600';
        $table = 'w-full border-collapse text-[13px] [&_td]:border-b [&_td]:border-black/[.08] [&_td]:px-2 [&_td]:py-1.5 [&_td]:align-top [&_th]:border-b [&_th]:border-black/[.08] [&_th]:px-2 [&_th]:py-1.5 [&_th]:text-left [&_th]:font-medium [&_th]:text-gray-600 [&_tbody:last-child>tr:last-child>td]:border-b-0 max-sm:[&_td]:whitespace-nowrap max-sm:[&_th]:whitespace-nowrap';
        // Tables scroll inside their card rather than squeezing on a narrow screen.
        $tableWrap = 'relative -mx-4 overflow-x-auto px-4 sm:-mx-[18px] sm:px-[18px]';
        $input = 'block w-full rounded-lg border-black/[.14] text-sm text-gray-900 focus:border-blue-600 focus:ring-blue-600';
        $label = 'mb-1 block text-[13px] text-gray-600';
        $day = fn ($date) => $date ? $date->format($date->year === today()->year ? 'j M' : 'j M Y') : '—';
        $date = fn ($date) => $date ? $date->format('j M Y') : '—';
        // Links between sections: without JavaScript they open the page on that tab.
        $tabUrl = fn (string $tab) => route('clients.show', [$client, 'tab' => $tab]);

        $status = $statuses[$client->subscriptionStatus()] ?? $statuses['none'];
        $website = $client->link && in_array(strtolower((string) parse_url($client->link, PHP_URL_SCHEME)), ['http', 'https'], true) ? $client->link : null;
        $paymentButton = $user->can('payments.edit') && isset($page['payments']);
        // The record-payment form opens for a refused payment, or from the header button without JavaScript.
        $paying = $paymentButton && (old('_form') === 'payment' || request('record') === 'payment');
    @endphp

    <div x-data="clientPage(@js(array_keys($tabs)), @js($tab), @js($paying))"
         class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        {{-- Shown above the tabs, so the result of a form in any tab (or a refused delete) is seen. --}}
        <x-flash />

        <div>
            <nav aria-label="Breadcrumb" class="mb-1.5 text-[13px] text-gray-600">
                <a href="{{ route('clients.index') }}" class="hover:underline">Clients</a> / <span aria-current="page">{{ $client->name }}</span>
            </nav>
            <div class="flex flex-wrap items-end gap-4">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h1 class="text-[22px] font-semibold tracking-tight">{{ $client->name }}</h1>
                        @include('dashboard.badge', ['tone' => $status[1], 'text' => $status[0]])
                    </div>
                    <div class="mt-1 flex flex-wrap gap-x-3.5 gap-y-1 text-[13px] text-gray-600">
                        @if($client->location)
                            <span class="inline-flex items-center gap-1"><x-heroicon-o-map-pin class="h-3.5 w-3.5" aria-hidden="true" />{{ $client->location }}</span>
                        @endif
                        <span>{{ $client->branches->count() }} {{ Str::plural('branch', $client->branches->count()) }}</span>
                        @if($website)
                            <a href="{{ $website }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-w-0 items-center gap-1 text-blue-700 hover:underline">
                                <x-heroicon-o-arrow-top-right-on-square class="h-3.5 w-3.5 shrink-0" aria-hidden="true" /><span class="truncate">{{ preg_replace('#^https?://#i', '', rtrim($website, '/')) }}</span>
                            </a>
                        @elseif($client->link)
                            <span class="truncate">{{ $client->link }}</span>
                        @endif
                    </div>
                </div>
                @if($user->can('tickets.edit') || $user->can('clients.edit') || $paymentButton)
                <div class="flex w-full flex-wrap gap-2 sm:ml-auto sm:w-auto">
                    @can('tickets.edit')
                        <a href="{{ route('tickets.create', ['client_id' => $client->id]) }}" class="btn-secondary">+ Ticket</a>
                    @endcan
                    @can('clients.edit')
                        <a href="{{ route('clients.edit', $client) }}" class="btn-secondary">Edit</a>
                    @endcan
                    @if($paymentButton)
                        <a href="{{ route('clients.show', [$client, 'tab' => 'money', 'record' => 'payment']) }}" class="btn-primary flex-1 sm:flex-none"
                           @click.prevent="recordPayment()">@include('dashboard.icon', ['name' => 'plus', 'class' => 'h-4 w-4'])Record payment</a>
                    @endif
                </div>
                @endif
            </div>
        </div>

        @include('clients.show.summary')

        {{-- On a narrow screen the row scrolls sideways, its right edge faded as a hint (as in x-list.views). --}}
        <div id="client-tabs" role="tablist" aria-label="Client sections" @keydown="onKey($event)"
             class="relative flex scroll-mt-20 gap-0.5 overflow-x-auto shadow-[inset_0_-1px_0_rgba(11,11,11,.14)] [scrollbar-width:none] pr-6 scroll-pr-6 [mask-image:linear-gradient(to_right,#000_calc(100%-1.5rem),transparent)] has-[:focus-visible]:[mask-image:none]">
            @foreach($tabs as $key => $count)
                <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}"
                        aria-selected="{{ $tab === $key ? 'true' : 'false' }}" tabindex="{{ $tab === $key ? '0' : '-1' }}"
                        :aria-selected="(tab === @js($key)).toString()" :tabindex="tab === @js($key) ? 0 : -1" @click="open(@js($key))"
                        class="inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap border-b-2 border-transparent px-3 py-2.5 font-medium text-gray-600 hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-600 aria-selected:border-blue-600 aria-selected:text-blue-700">
                    {{ ClientPage::TABS[$key] }}
                    @if($count !== null)
                        <span class="rounded-full bg-gray-100 px-[7px] text-xs font-normal tabular-nums text-gray-600">{{ $count }}</span>
                    @endif
                </button>
            @endforeach
        </div>

        @foreach(array_keys($tabs) as $key)
            {{-- Focusable, so Tab reaches a panel that has no link or field of its own. --}}
            <section id="panel-{{ $key }}" role="tabpanel" aria-labelledby="tab-{{ $key }}" tabindex="0"
                     class="rounded-[10px] focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:ring-offset-2" @if($tab !== $key) hidden @endif :hidden="tab !== @js($key)">
                @include('clients.show.' . $key)
            </section>
        @endforeach
    </div>

    <script>
        // Tabs: click, arrow keys, Home and End. The address keeps the open tab (?tab=), so a
        // reload, or a form in the tab sent back with errors, opens the same tab again.
        document.addEventListener('alpine:init', () => {
            Alpine.data('clientPage', (tabs, initial, paying) => ({
                tab: initial,
                paying,
                init() {
                    this.remember();
                    this.$nextTick(() => this.reveal());
                },
                // Focus goes to the tab (or the field asked for): the link that was clicked may be in
                // the panel that is now hidden, which would drop focus to the top of the page.
                open(id, { scroll = false, focus = 'tab-' + id } = {}) {
                    if (! tabs.includes(id)) return;
                    this.tab = id;
                    this.remember();
                    this.$nextTick(() => {
                        this.reveal();
                        if (scroll) {
                            const smooth = ! window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                            document.getElementById('client-tabs').scrollIntoView({ behavior: smooth ? 'smooth' : 'auto', block: 'start' });
                        }
                        document.getElementById(focus)?.focus({ preventScroll: scroll });
                    });
                },
                recordPayment() {
                    this.paying = true;
                    this.open('money', { focus: 'payment-amount' });
                },
                onKey(event) {
                    const i = tabs.indexOf(this.tab);
                    const next = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: tabs.length - 1 }[event.key];
                    if (next === undefined) return;
                    event.preventDefault();
                    const id = tabs[(next + tabs.length) % tabs.length];
                    this.open(id);
                },
                // Old tab names, and a tab chosen by a redirect, become ?tab=<tab> in the address.
                remember() {
                    const url = new URL(window.location.href);
                    if (url.searchParams.get('tab') === this.tab || (this.tab === 'overview' && ! url.searchParams.has('tab'))) return;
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
