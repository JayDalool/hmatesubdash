{{-- Key figures; each tile opens the tab behind it. A tile is left out when the user may not see its data. --}}
@use('App\Support\Money')
@php
    $backups = $page['backups'] ?? null;
    $access = $page['access'] ?? null;
    $tiles = 1 + collect([isset($page['payments']), isset($page['tickets']), $backups || $access])->filter()->count();
    $columns = [1 => 'grid-cols-2', 2 => 'grid-cols-2', 3 => 'grid-cols-2 lg:grid-cols-3', 4 => 'grid-cols-2 xl:grid-cols-4'][$tiles];
    $tileLabel = 'text-xs font-medium text-gray-600 sm:text-[13px]';
    $tileValue = 'mb-0.5 mt-1 text-[17px] font-semibold leading-tight tracking-tight tabular-nums sm:text-xl';
    $tileLine = 'flex flex-wrap gap-x-2.5 gap-y-0.5 text-xs text-gray-600 sm:text-[13px]';
    $next = $licenses['next'];
@endphp
<div class="grid gap-2 sm:gap-3 {{ $columns }}">
    <a href="{{ $tabUrl('licenses') }}" class="{{ $tile }}" @click.prevent="open('licenses', { scroll: true })">
        <div class="{{ $tileLabel }}">Licenses</div>
        <div class="{{ $tileValue }}">{{ $licenses['active'] }} active</div>
        <div class="{{ $tileLine }}">
            @if($next)
                <span>Next renewal {{ $day($next->end_date) }} · {{ $next->plan?->name ?? $next->product?->name }}, {{ $next->branch?->name ?? 'whole client' }}</span>
            @elseif($licenses['rows']->isEmpty())
                <span>No licenses</span>
            @else
                <span>No renewal due</span>
            @endif
            @if($licenses['expiring'])
                <span class="{{ $flag('warning') }}">@include('dashboard.icon', ['name' => 'clock']){{ $licenses['expiring'] }} expiring</span>
            @endif
            @if($licenses['expired'])
                <span class="{{ $flag('critical') }}">@include('dashboard.icon', ['name' => 'stop']){{ $licenses['expired'] }} expired</span>
            @endif
        </div>
    </a>

    @isset($page['payments'])
        @php
            $year = $page['payments']['year'] ?: [\App\Support\Settings::currency() => 0];
            $commercial = $page['commercial'] ?? null;
        @endphp
        <a href="{{ $tabUrl('money') }}" class="{{ $tile }}" @click.prevent="open('money', { scroll: true })">
            <div class="{{ $tileLabel }}">Paid in {{ today()->year }}</div>
            <div class="{{ $tileValue }} flex flex-wrap items-baseline gap-x-3">
                @foreach($year as $code => $amount)
                    <span class="whitespace-nowrap">{{ number_format($amount, 2) }}<span class="ml-1 text-xs font-medium tracking-normal text-gray-600 sm:text-[13px]">{{ $code }}</span></span>
                @endforeach
            </div>
            {{-- What is owed needs the contracts, so only users who may see them get this line. --}}
            @if($commercial)
                <div class="{{ $tileLine }}">
                    @if($commercial['overdue'])
                        <span class="{{ $flag('critical') }}">@include('dashboard.icon', ['name' => 'stop']){{ Money::formatTotals($commercial['overdue']) }} overdue</span>
                    @elseif($commercial['balance'])
                        <span>{{ Money::formatTotals($commercial['balance']) }} owed</span>
                    @else
                        <span class="{{ $flag('good') }}">@include('dashboard.icon', ['name' => 'check'])Nothing owed</span>
                    @endif
                </div>
            @endif
        </a>
    @endisset

    @isset($page['tickets'])
        @php $tickets = $page['tickets']; @endphp
        <a href="{{ $tabUrl('support') }}" class="{{ $tile }}" @click.prevent="open('support', { scroll: true })">
            <div class="{{ $tileLabel }}">Open tickets</div>
            <div class="{{ $tileValue }}">{{ $tickets['open'] }}</div>
            <div class="{{ $tileLine }}">
                @if($tickets['critical'])
                    <span class="{{ $flag('critical') }}">@include('dashboard.icon', ['name' => 'stop']){{ $tickets['critical'] }} critical</span>
                @endif
                @if($tickets['overdue'])
                    <span class="{{ $flag('serious') }}">@include('dashboard.icon', ['name' => 'clock']){{ $tickets['overdue'] }} past target</span>
                @endif
                @if(! $tickets['critical'] && ! $tickets['overdue'])
                    <span>{{ $tickets['open'] ? 'None critical or past target' : 'Nothing open' }}</span>
                @endif
            </div>
        </a>
    @endisset

    @if($backups || $access)
        @php
            $worst = $backups['worst'] ?? null;
            $backupText = [
                'ok' => 'Backup OK', 'failed' => 'Backup failed', 'outdated' => 'Backup out of date',
                'not_configured' => 'Backup not configured', 'unknown' => 'No backup result yet',
            ];
        @endphp
        <a href="{{ $tabUrl('support') }}" class="{{ $tile }}" @click.prevent="open('support', { scroll: true })">
            <div class="{{ $tileLabel }}">{{ $backups && $access ? 'Backup and access' : ($backups ? 'Backups' : 'Live access') }}</div>
            @if($backups)
                <div class="{{ $tileValue }}">
                    @if($worst)
                        <span class="{{ $flag($healthTone[$worst]) }}">@include('dashboard.icon', ['name' => $healthIcon[$worst], 'class' => 'h-4 w-4'])<span>{{ $backupText[$worst] }}</span></span>
                    @else
                        <span class="text-gray-600">No backups tracked</span>
                    @endif
                </div>
            @endif
            @if($access)
                @php
                    $accessParts = array_values(array_filter([
                        $access['in_session'] ? ['Live access in session now', null] : null,
                        ! $access['in_session'] && $access['approved'] ? ['Live access approved', null] : null,
                        $access['waiting'] ? [$access['waiting'] . ' waiting for approval', 'warning'] : null,
                        $access['owed'] ? [$access['owed'] . ' ' . Str::plural('summary', $access['owed']) . ' owed', 'warning'] : null,
                    ]));
                @endphp
                @unless($backups)
                    <div class="{{ $tileValue }}">{{ $access['in_session'] ? 'In session' : ($access['waiting'] ? $access['waiting'] . ' waiting' : 'None live') }}</div>
                @endunless
                <div class="{{ $tileLine }}">
                    @forelse($accessParts as [$text, $tone])
                        <span class="{{ $tone ? $flag($tone) : '' }}">{{ $text }}</span>
                    @empty
                        <span>No live access now</span>
                    @endforelse
                </div>
            @elseif($backups && $backups['last_success'])
                <div class="{{ $tileLine }}">Last good copy {{ $day($backups['last_success']) }}</div>
            @endif
        </a>
    @endif
</div>
