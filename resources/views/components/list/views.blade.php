@props(['views', 'current', 'label'])

{{-- Status views as links with their counts. $views: key => [label, count, tone]; tone ('warning',
     'critical' or null) colours a count above zero, and a null count shows none. The first view is the
     default one, so its link drops ?view=. Links keep the search, filters and sort, and go back to the
     first page. On a narrow screen the row scrolls sideways: its right edge fades out as a hint that
     more views are off-screen. The fade lies over end padding, so the last view scrolls clear of it
     and no view fades when the row fits. A view focused by keyboard scrolls clear of the edge (scroll
     padding) and the fade is off meanwhile, so the view and its ring show in full. --}}
@php
    $first = array_key_first($views);
    $countTone = ['warning' => 'bg-[#fff5dc] text-[#7a5200]', 'critical' => 'bg-[#fdecec] text-[#a32222]'];
@endphp
<nav aria-label="{{ $label }}"
     class="flex gap-0.5 overflow-x-auto shadow-[inset_0_-1px_0_rgba(11,11,11,.14)] [scrollbar-width:none] pr-6 scroll-pr-6 [mask-image:linear-gradient(to_right,#000_calc(100%-1.5rem),transparent)] has-[:focus-visible]:[mask-image:none]">
    @foreach($views as $key => [$text, $count, $tone])
        <a href="{{ \App\Support\ListPage::url(['view' => $key === $first ? null : $key]) }}"
           @if($key === $current) aria-current="true" @endif
           @class([
               'inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap border-b-2 px-3 py-2 font-medium focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-600',
               'border-blue-600 text-blue-700' => $key === $current,
               'border-transparent text-gray-600 hover:text-gray-900' => $key !== $current,
           ])>
            {{ $text }}
            @if($count !== null)
                <span class="rounded-full px-[7px] text-xs font-normal tabular-nums {{ $count > 0 && $tone ? $countTone[$tone] : 'bg-gray-100 text-gray-600' }}">{{ $count }}</span>
            @endif
        </a>
    @endforeach
</nav>
