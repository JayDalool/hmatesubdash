{{-- Backup health (backups.view) and live access (access.view); either may be missing. --}}
@php
    $backups = $overview['backups'] ?? null;
    $access = $overview['access'] ?? null;
    $healthTone = ['ok' => 'good', 'failed' => 'serious', 'outdated' => 'warning', 'not_configured' => 'off', 'unknown' => 'suspended'];
    $healthIcon = ['ok' => 'check', 'failed' => 'alert', 'outdated' => 'clock', 'not_configured' => 'stop', 'unknown' => 'clock'];
    $labels = \App\Models\BackupTarget::HEALTH_LABELS;
    $shown = 5;
@endphp
<section class="{{ $card }}" aria-labelledby="backups-heading">
    <div class="flex items-baseline gap-2">
        <h2 id="backups-heading" class="text-sm font-semibold">{{ $backups && $access ? 'Backups and live access' : ($backups ? 'Backups' : 'Live access') }}</h2>
        <a href="{{ $backups ? route('backups.index') : route('access.index') }}" class="{{ $link }} ml-auto">{{ $backups ? 'Backups' : 'Requests' }}</a>
    </div>
    @if($backups)
        <p class="mb-3 mt-0.5 text-[13px] text-gray-600">{{ $backups['tracked'] }} {{ Str::plural('backup', $backups['tracked']) }} tracked · {{ $backups['at_risk'] }} {{ $backups['at_risk'] === 1 ? 'needs' : 'need' }} attention @if($backups['overdue_followups'])· <span class="{{ $flag('warning') }}">{{ $backups['overdue_followups'] }} {{ Str::plural('follow-up', $backups['overdue_followups']) }} overdue</span>@endif</p>
        @if($backups['tracked'])
            <div class="mb-0.5 mt-1 flex h-2 gap-0.5" role="img"
                 aria-label="Backups: {{ collect($backups['by_health'])->map(fn ($n, $h) => $n . ' ' . strtolower($labels[$h]))->implode(', ') }}">
                @foreach($backups['by_health'] as $health => $n)
                    <span class="rounded {{ $tones[$healthTone[$health]]['dot'] }}" style="flex: {{ $n }}"></span>
                @endforeach
            </div>
            <ul class="mt-3">
                @foreach(array_slice($backups['targets'], 0, $shown) as $row)
                    @php $tone = $tones[$healthTone[$row['health']]]; @endphp
                    <li class="flex items-center gap-2.5 border-t border-black/[.08] py-[7px] text-[13px]">
                        <span class="h-2.5 w-2.5 shrink-0 rounded-[3px] {{ $tone['dot'] }}" aria-hidden="true"></span>
                        <a href="{{ route('backups.show', $row['target']) }}" class="min-w-0 flex-1 truncate text-gray-900 hover:underline">{{ $row['target']->client?->name }} · {{ $row['target']->name }}</a>
                        <span class="inline-flex items-center gap-1 whitespace-nowrap font-medium {{ $tone['text'] }}">@include('dashboard.icon', ['name' => $healthIcon[$row['health']]]){{ $labels[$row['health']] }}</span>
                    </li>
                @endforeach
            </ul>
            @if(count($backups['targets']) > $shown)
                <a href="{{ route('backups.index') }}" class="{{ $link }} mt-1 inline-block">{{ count($backups['targets']) - $shown }} more</a>
            @endif
        @endif
    @endif
    @if($access)
        @if(! $backups)
            <p class="mb-3 mt-0.5 text-[13px] text-gray-600">Sessions into customer environments</p>
        @endif
        <div class="mt-3 flex justify-between gap-3 border-t border-black/[.08] pt-2.5 text-[13px] text-gray-600">
            <span>Live access</span>
            {{-- Live sessions are on the Open view; the waiting ones have their own. --}}
            <span class="text-right">
                <a href="{{ route('access.index') }}" class="hover:underline">{{ $access['live'] }} {{ Str::plural('session', $access['live']) }} live</a> ·
                <a href="{{ route('access.index', ['view' => 'pending']) }}" class="hover:underline {{ $access['pending'] ? $flag('warning') : '' }}">{{ $access['pending'] }} waiting</a>
            </span>
        </div>
    @endif
</section>
