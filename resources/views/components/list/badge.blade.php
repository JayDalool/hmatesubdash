@props(['status' => null, 'tone' => 'off', 'text' => null, 'dot' => true])

{{-- Status pill in the dashboard's colours (dashboard/badge.blade.php): a dot and the word, never the
     colour alone. Give a license or client status as $status, or a $tone and $text; a $text next to a
     $status replaces its word. :dot="false" for a column next to one that already has dots (ticket priority). --}}
@php
    $statuses = [
        'active' => ['Active', 'good'], 'expiring' => ['Expiring', 'warning'], 'expired' => ['Expired', 'critical'],
        'suspended' => ['Suspended', 'suspended'], 'cancelled' => ['Cancelled', 'off'], 'terminated' => ['Terminated', 'off'],
        'none' => ['No license', 'off'],
    ];
    if ($status !== null) {
        [$word, $tone] = $statuses[$status] ?? [ucfirst($status), 'off'];
        $text ??= $word;
    }
    $tones = [
        'good' => ['bg-[#0aac23]', 'text-[#006c10] bg-[#e7f6ea]'],
        'warning' => ['bg-[#fbb315]', 'text-[#7a5200] bg-[#fff5dc]'],
        'serious' => ['bg-[#f18a59]', 'text-[#9a4416] bg-[#fdeee6]'],
        'critical' => ['bg-[#dc3c3d]', 'text-[#a32222] bg-[#fdecec]'],
        'suspended' => ['bg-[#6b7a90]', 'text-[#3d4b5e] bg-[#eef1f5]'],
        'off' => ['bg-[#a3a3a3]', 'text-[#555] bg-[#f1f1f1]'],
        'info' => ['bg-blue-600', 'text-blue-700 bg-blue-50'],
        'violet' => ['bg-[#7c5cd6]', 'text-[#5b3fb3] bg-[#f1edfd]'],
    ];
    [$dotColour, $colours] = $tones[$tone] ?? $tones['off'];
@endphp
@if($dot)
    <span class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full py-px pl-[7px] pr-2 text-xs font-medium {{ $colours }}"><span class="h-[7px] w-[7px] shrink-0 rounded-full {{ $dotColour }}" aria-hidden="true"></span>{{ $text }}</span>
@else
    <span class="inline-flex items-center whitespace-nowrap rounded-full px-2 py-px text-xs font-medium {{ $colours }}">{{ $text }}</span>
@endif
