@props(['rows' => null, 'caption'])

{{-- The list table in its card, with "Showing X–Y of Z" and Previous/Next under it. $rows is the page's
     paginator; leave it out for a short list shown whole (the tabs of the branch page). The head slot
     holds the header cells, the default slot the rows.

     Below 640px each row becomes a short entry: the cell marked data-cell="main" (name and its second
     line) and the one marked data-cell="status" share the first line; the other cells wrap below it.
     A cell with nothing to say on a phone gets max-sm:!hidden. The thead is hidden there, so cells that
     need their column name carry a visible label for phones (sm:hidden). On wider screens the table
     scrolls inside the card rather than squeezing. --}}
@php
    $table = implode(' ', [
        'w-full border-collapse text-[13px]',
        '[&_th]:whitespace-nowrap [&_th]:border-b [&_th]:border-black/[.08] [&_th]:bg-[#fbfbfc] [&_th]:px-3.5 [&_th]:py-2 [&_th]:text-left [&_th]:text-xs [&_th]:font-medium [&_th]:text-gray-600',
        '[&_td]:whitespace-nowrap [&_td]:border-b [&_td]:border-black/[.08] [&_td]:px-3.5 [&_td]:py-2.5 [&_td]:align-middle',
        '[&_td[data-cell=main]]:min-w-[220px] [&_td[data-cell=main]]:whitespace-normal',
        '[&_tbody_tr:last-child_td]:border-b-0 [&_tbody_tr:hover]:bg-[#fafbfc]',
        'max-sm:block max-sm:[&_thead]:hidden max-sm:[&_tbody]:block',
        'max-sm:[&_tbody_tr]:flex max-sm:[&_tbody_tr]:flex-wrap max-sm:[&_tbody_tr]:items-baseline max-sm:[&_tbody_tr]:gap-x-3 max-sm:[&_tbody_tr]:gap-y-[3px] max-sm:[&_tbody_tr]:border-b max-sm:[&_tbody_tr]:border-black/[.08] max-sm:[&_tbody_tr]:px-3.5 max-sm:[&_tbody_tr]:py-[11px] max-sm:[&_tbody_tr:last-child]:border-b-0',
        'max-sm:[&_td]:order-2 max-sm:[&_td]:block max-sm:[&_td]:min-w-0 max-sm:[&_td]:border-0 max-sm:[&_td]:p-0 max-sm:[&_td]:text-left max-sm:[&_td]:text-xs max-sm:[&_td]:text-gray-600 max-sm:[&_td]:whitespace-normal',
        'max-sm:[&_td[data-cell=main]]:order-none max-sm:[&_td[data-cell=main]]:min-w-0 max-sm:[&_td[data-cell=main]]:flex-[1_1_calc(100%_-_140px)] max-sm:[&_td[data-cell=main]]:text-[13px] max-sm:[&_td[data-cell=main]]:text-gray-900',
        'max-sm:[&_td[data-cell=status]]:order-1 max-sm:[&_td[data-cell=status]]:flex-[0_0_128px] max-sm:[&_td[data-cell=status]]:text-right',
    ]);
@endphp
<div class="overflow-hidden rounded-[10px] border border-black/[.08] bg-white">
    <div class="overflow-x-auto">
        <table class="{{ $table }}">
            <caption class="sr-only">{{ $caption }}</caption>
            <thead><tr>{{ $head }}</tr></thead>
            <tbody>{{ $slot }}</tbody>
        </table>
    </div>
    @if($rows !== null && $rows->total() > 0)
        <div class="flex flex-wrap items-center gap-2.5 border-t border-black/[.08] px-3.5 py-2.5 text-[13px] text-gray-600">
            @if($rows->hasPages())
                <span>Showing {{ $rows->firstItem() }}–{{ $rows->lastItem() }} of {{ $rows->total() }}</span>
                <nav aria-label="Pages" class="ml-auto flex gap-1.5">
                    @foreach(['Previous' => $rows->previousPageUrl(), 'Next' => $rows->nextPageUrl()] as $text => $url)
                        @if($url)
                            <a href="{{ $url }}" rel="{{ $text === 'Previous' ? 'prev' : 'next' }}" class="btn-secondary btn-sm">{{ $text }}</a>
                        @else
                            <span class="btn-secondary btn-sm cursor-not-allowed opacity-50" aria-disabled="true">{{ $text }}</span>
                        @endif
                    @endforeach
                </nav>
            @else
                <span>Showing {{ $rows->total() }} of {{ $rows->total() }}</span>
            @endif
        </div>
    @endif
</div>
