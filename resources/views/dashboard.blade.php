{{-- resources/views/dashboard.blade.php --}}
{{-- Figures from App\Support\Overview. Each section exists only when the user may see that area. --}}
@use('App\Support\Money')
<x-app-layout>
    @php
        // Status colours: the dot or bar, the text on a wash, the wash. Text never uses a bar colour.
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
        ];

        $card = 'min-w-0 rounded-[10px] border border-black/[.08] bg-white px-4 py-4 sm:px-[18px]';
        $link = 'rounded-sm text-[13px] text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600';
        $toggle = 'ml-auto rounded-md border border-black/[.14] px-2 py-px text-xs text-gray-600 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600';
        $flag = fn (string $tone) => 'inline-flex items-center gap-1 font-medium ' . $tones[$tone]['text'];

        $byStatus = $overview['subscriptions']['by_status'];
        $productName = $overview['products']->firstWhere('id', $overview['product_id'])?->name;

        // The tile grid keeps tiles a sensible width for one to four tiles.
        $tiles = 1 + collect(['commercial', 'payments', 'tickets'])->filter(fn ($b) => isset($overview[$b]))->count();
        $tileColumns = [1 => 'sm:grid-cols-2', 2 => 'sm:grid-cols-2', 3 => 'sm:grid-cols-2 lg:grid-cols-3', 4 => 'sm:grid-cols-2 xl:grid-cols-4'][$tiles];
        $tile = $card . ' block hover:border-black/[.14] hover:shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600';

        $bottom = collect(['tickets', 'leads'])->filter(fn ($b) => isset($overview[$b]))->count() + (isset($overview['backups']) || isset($overview['access']) ? 1 : 0);
    @endphp

    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        <x-flash />

        <div class="flex flex-wrap items-end gap-4">
            <div>
                <h1 class="text-[22px] font-semibold tracking-tight">Dashboard</h1>
                <p class="mt-0.5 text-gray-600">{{ today()->format('l j F Y') }}</p>
            </div>
            @can('clients.edit')
                <div class="ml-auto flex gap-2">
                    <a href="{{ route('clients.create') }}" class="btn-primary">@include('dashboard.icon', ['name' => 'plus', 'class' => 'h-4 w-4'])Add client</a>
                </div>
            @endcan
        </div>

        {{-- Narrows the subscription figures: tile, status, renewals and the subscription rows below. --}}
        <form method="GET" action="{{ route('dashboard') }}" class="flex flex-wrap gap-2">
            <select name="product_id" aria-label="Product" onchange="this.form.submit()"
                    class="h-[34px] rounded-lg border-black/[.14] bg-white py-0 pl-2.5 pr-8 text-sm text-gray-900 focus:border-blue-600 focus:ring-blue-600">
                <option value="">All products</option>
                @foreach($overview['products'] as $product)
                    <option value="{{ $product->id }}" @selected($overview['product_id'] === $product->id)>{{ $product->name }}</option>
                @endforeach
            </select>
            <noscript><button class="btn-secondary btn-sm">Show</button></noscript>
        </form>

        {{-- Key figures; each tile opens the list behind it --}}
        <div class="grid grid-cols-1 gap-4 {{ $tileColumns }}">
            <a href="{{ route('licenses.index') }}" class="{{ $tile }}">
                <div class="text-[13px] font-medium text-gray-600">Active subscriptions</div>
                <div class="mb-1 mt-1.5 text-[28px] font-semibold leading-tight tracking-tight tabular-nums">{{ $byStatus['active'] ?? 0 }}<span class="ml-1 text-sm font-medium tracking-normal text-gray-600">of {{ array_sum($byStatus) }}</span></div>
                <div class="flex flex-wrap gap-x-2.5 gap-y-1 text-[13px] text-gray-600">
                    @if($byStatus['expiring'] ?? 0)
                        <span class="{{ $flag('warning') }}">@include('dashboard.icon', ['name' => 'clock']){{ $byStatus['expiring'] }} expiring</span>
                    @endif
                    @if($byStatus['expired'] ?? 0)
                        <span class="{{ $flag('critical') }}">@include('dashboard.icon', ['name' => 'stop']){{ $byStatus['expired'] }} expired</span>
                    @endif
                    @if(! ($byStatus['expiring'] ?? 0) && ! ($byStatus['expired'] ?? 0))
                        <span>None expiring or expired</span>
                    @endif
                </div>
            </a>

            @isset($overview['commercial'])
                @php
                    $commercial = $overview['commercial'];
                    $overdue = array_filter($commercial['overdue']);
                    // The currency is beside the balance when there is only one.
                    $overdueText = count($commercial['balance']) > 1 ? Money::formatTotals($overdue) : number_format(array_sum($overdue), 2);
                @endphp
                <a href="{{ route('contracts.index') }}" class="{{ $tile }}">
                    <div class="text-[13px] font-medium text-gray-600">Money owed</div>
                    @include('dashboard.amounts', ['totals' => $commercial['balance']])
                    <div class="flex flex-wrap gap-x-2.5 gap-y-1 text-[13px] text-gray-600">
                        @if($commercial['overdue_contracts'])
                            <span class="{{ $flag('critical') }}">@include('dashboard.icon', ['name' => 'stop']){{ $overdueText }} overdue</span>
                        @endif
                        <span>{{ $commercial['open_contracts'] }} open {{ Str::plural('contract', $commercial['open_contracts']) }}</span>
                    </div>
                </a>
            @endisset

            @isset($overview['payments'])
                <a href="{{ route('reports.show', ['payments', 'from' => today()->startOfMonth()->toDateString(), 'to' => today()->endOfMonth()->toDateString()]) }}" class="{{ $tile }}">
                    <div class="text-[13px] font-medium text-gray-600">Received in {{ today()->format('F') }}</div>
                    @include('dashboard.amounts', ['totals' => $overview['payments']['this_month']])
                    <div class="text-[13px] text-gray-600">{{ today()->startOfMonth()->subMonth()->format('F') }}: {{ Money::formatTotals($overview['payments']['last_month']) }}</div>
                </a>
            @endisset

            @isset($overview['tickets'])
                @php $tickets = $overview['tickets']; @endphp
                <a href="{{ route('tickets.index') }}" class="{{ $tile }}">
                    <div class="text-[13px] font-medium text-gray-600">Open tickets</div>
                    <div class="mb-1 mt-1.5 text-[28px] font-semibold leading-tight tracking-tight tabular-nums">{{ $tickets['open'] }}</div>
                    <div class="flex flex-wrap gap-x-2.5 gap-y-1 text-[13px] text-gray-600">
                        @if($tickets['critical'])
                            <span class="{{ $flag('critical') }}">@include('dashboard.icon', ['name' => 'stop']){{ $tickets['critical'] }} critical</span>
                        @endif
                        @if($tickets['overdue'])
                            <span class="{{ $flag('serious') }}">@include('dashboard.icon', ['name' => 'clock']){{ $tickets['overdue'] }} past target</span>
                        @endif
                        @if(! $tickets['critical'] && ! $tickets['overdue'])
                            <span>None critical or past target</span>
                        @endif
                    </div>
                </a>
            @endisset
        </div>

        {{-- Without the payments chart, status and renewals stack beside the list. Cards in one
             row share its height ($fill); stacked cards keep their own. --}}
        @isset($overview['payments'])
            <div class="grid grid-cols-1 gap-4 xl:grid-cols-12">
                <div class="min-w-0 xl:col-span-8">@include('dashboard.payments', ['fill' => 'h-full'])</div>
                <div class="min-w-0 xl:col-span-4">@include('dashboard.status', ['fill' => 'h-full'])</div>
            </div>
            <div class="grid grid-cols-1 gap-4 xl:grid-cols-12">
                <div class="min-w-0 xl:col-span-7">@include('dashboard.attention', ['fill' => 'h-full'])</div>
                <div class="min-w-0 xl:col-span-5">@include('dashboard.renewals', ['fill' => 'h-full'])</div>
            </div>
        @else
            <div class="grid grid-cols-1 items-start gap-4 xl:grid-cols-12">
                <div class="min-w-0 xl:col-span-7">@include('dashboard.attention', ['fill' => ''])</div>
                <div class="min-w-0 space-y-4 xl:col-span-5">
                    @include('dashboard.status', ['fill' => ''])
                    @include('dashboard.renewals', ['fill' => ''])
                </div>
            </div>
        @endisset

        @if($bottom)
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 {{ $bottom === 3 ? 'xl:grid-cols-3' : '' }}">
                @isset($overview['tickets'])
                    @include('dashboard.tickets')
                @endisset
                @isset($overview['leads'])
                    @include('dashboard.pipeline')
                @endisset
                @if(isset($overview['backups']) || isset($overview['access']))
                    @include('dashboard.backups')
                @endif
            </div>
        @endif
    </div>
</x-app-layout>
