{{-- Open tickets by status, and by priority (tickets.view). --}}
@php
    $tickets = $overview['tickets'];
    $rows = collect($tickets['by_status'])->map(fn ($n, $status) => [
        'name' => config("tickets.statuses.{$status}", ucfirst($status)),
        'value' => $n,
        'display' => number_format($n),
        'tip' => config("tickets.statuses.{$status}", ucfirst($status)) . ' · open tickets',
    ])->values()->all();
@endphp
<section class="{{ $card }}" aria-labelledby="tickets-heading">
    <div class="flex items-baseline gap-2">
        <h2 id="tickets-heading" class="text-sm font-semibold">Support tickets</h2>
        <a href="{{ route('tickets.index') }}" class="{{ $link }} ml-auto">Inbox</a>
    </div>
    <p class="mb-3 mt-0.5 text-[13px] text-gray-600">{{ $tickets['open'] }} open · {{ $tickets['resolved_this_month'] }} resolved this month</p>
    @include('dashboard.bar-list', ['rows' => $rows])
    <div class="mt-3 flex justify-between gap-3 border-t border-black/[.08] pt-2.5 text-[13px] text-gray-600">
        <span>By priority</span>
        <span class="text-right">
            @forelse($tickets['by_priority'] as $priority => $n)
                @if(! $loop->first) · @endif
                <span class="{{ $priority === 'critical' ? $flag('critical') : '' }}">{{ $n }} {{ strtolower(config("tickets.priorities.{$priority}.label", $priority)) }}</span>
            @empty
                No open tickets
            @endforelse
        </span>
    </div>
</section>
