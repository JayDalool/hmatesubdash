@props(['status' => null, 'tone' => 'off', 'text' => null])

{{-- Status pill in the dashboard's colours (dashboard/badge.blade.php): a dot and the word, never the
     colour alone. Give a license or client status as $status, or a $tone and $text. --}}
@php
    $statuses = [
        'active' => ['Active', 'good'], 'expiring' => ['Expiring', 'warning'], 'expired' => ['Expired', 'critical'],
        'suspended' => ['Suspended', 'suspended'], 'cancelled' => ['Cancelled', 'off'], 'terminated' => ['Terminated', 'off'],
        'none' => ['No license', 'off'],
    ];
    if ($status !== null) {
        [$text, $tone] = $statuses[$status] ?? [ucfirst($status), 'off'];
    }
    $tones = [
        'good' => ['bg-[#0aac23]', 'text-[#006c10] bg-[#e7f6ea]'],
        'warning' => ['bg-[#fbb315]', 'text-[#7a5200] bg-[#fff5dc]'],
        'serious' => ['bg-[#f18a59]', 'text-[#9a4416] bg-[#fdeee6]'],
        'critical' => ['bg-[#dc3c3d]', 'text-[#a32222] bg-[#fdecec]'],
        'suspended' => ['bg-[#6b7a90]', 'text-[#3d4b5e] bg-[#eef1f5]'],
        'off' => ['bg-[#a3a3a3]', 'text-[#555] bg-[#f1f1f1]'],
        'info' => ['bg-blue-600', 'text-blue-700 bg-blue-50'],
    ];
    [$dot, $colours] = $tones[$tone] ?? $tones['off'];
@endphp
<span class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full py-px pl-[7px] pr-2 text-xs font-medium {{ $colours }}"><span class="h-[7px] w-[7px] shrink-0 rounded-full {{ $dot }}" aria-hidden="true"></span>{{ $text }}</span>
