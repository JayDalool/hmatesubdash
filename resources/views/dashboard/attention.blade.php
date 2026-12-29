{{-- One list across the areas the user may see, most urgent first (App\Support\Overview::mostUrgent). --}}
@php
    $attention = $overview['attention'];
    $icons = ['critical' => 'stop', 'serious' => 'alert', 'warning' => 'clock', 'info' => 'target'];
    $severityTone = ['critical' => 'critical', 'serious' => 'serious', 'warning' => 'warning', 'info' => 'info'];
@endphp
<section class="{{ $card }} {{ $fill }}" aria-labelledby="attention-heading">
    <div class="flex items-baseline gap-2">
        <h2 id="attention-heading" class="text-sm font-semibold">Needs attention</h2>
        <a href="{{ route('licenses.index', ['view' => 'renewal']) }}" class="{{ $link }} ml-auto">Licenses needing renewal</a>
    </div>
    <p class="mb-3 mt-0.5 text-[13px] text-gray-600">
        Most urgent first{{ $attention['total'] > count($attention['items']) ? ' · ' . count($attention['items']) . ' of ' . $attention['total'] . ' shown' : '' }}
    </p>
    @if($attention['items'])
        <ul>
            @foreach($attention['items'] as $item)
                @php $tone = $tones[$severityTone[$item['severity']]]; @endphp
                <li class="grid grid-cols-[22px_minmax(0,1fr)_auto] items-start gap-2.5 border-t border-black/[.08] py-2.5 first:border-t-0 first:pt-0.5">
                    <span class="grid h-[22px] w-[22px] place-items-center rounded-md {{ $tone['wash'] }} {{ $tone['text'] }}">@include('dashboard.icon', ['name' => $icons[$item['severity']], 'stroke' => 2.2])</span>
                    <div class="min-w-0">
                        <div class="font-medium"><span class="mr-1.5 text-[11px] font-semibold uppercase tracking-[.04em] {{ $tone['text'] }}">{{ $item['label'] }}</span>{{ $item['title'] }}</div>
                        <div class="text-[13px] text-gray-600">{{ $item['meta'] }}</div>
                    </div>
                    <a href="{{ $item['url'] }}" class="{{ $link }} whitespace-nowrap pt-px">{{ $item['action'] }}<span class="sr-only">: {{ $item['title'] }}</span></a>
                </li>
            @endforeach
        </ul>
    @else
        <p class="text-[13px] text-gray-600">Nothing needs attention right now.</p>
    @endif
</section>
