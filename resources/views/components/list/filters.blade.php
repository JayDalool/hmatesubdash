@props(['search' => '', 'placeholder', 'label', 'clear' => null, 'note' => null])

{{-- Search and filters for a list (GET). Enter in the search box sends it; the filter selects in the slot
     send it as they change (x-list.select). The view and sort ride along in hidden fields; the page
     number does not, so a new search starts on page 1. $clear: the address without the search and
     filters, shown as a link while any is set. Without JavaScript, the Apply button (visible once it
     has focus) sends the filters. --}}
<form method="GET" action="{{ request()->url() }}" role="search" class="flex flex-wrap items-center gap-2">
    @foreach(['view', 'sort', 'dir'] as $param)
        @if(is_string(request()->query($param)) && request()->query($param) !== '')
            <input type="hidden" name="{{ $param }}" value="{{ request()->query($param) }}">
        @endif
    @endforeach
    <label class="flex h-[34px] w-full items-center gap-2 rounded-lg border border-black/[.14] bg-white px-2.5 text-gray-400 focus-within:border-blue-600 focus-within:ring-1 focus-within:ring-blue-600 sm:w-[300px]">
        <x-heroicon-o-magnifying-glass class="h-4 w-4 shrink-0" aria-hidden="true" />
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ $placeholder }}" aria-label="{{ $label }}"
               class="h-full min-w-0 flex-1 border-0 bg-transparent p-0 text-sm text-gray-900 placeholder:text-gray-400 focus:ring-0">
    </label>
    {{ $slot }}
    <button type="submit" class="sr-only rounded-md text-[13px] font-medium text-blue-700 focus:not-sr-only focus:px-2 focus:py-1 focus:outline-none focus:ring-2 focus:ring-blue-600">Apply</button>
    @if($clear)
        <a href="{{ $clear }}" class="inline-flex items-center gap-1 rounded-sm text-[13px] text-gray-600 hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">
            <x-heroicon-m-x-mark class="h-3.5 w-3.5" aria-hidden="true" />Clear filters
        </a>
    @endif
    @if($note)
        <span class="ml-auto hidden text-[13px] text-gray-600 sm:inline">{{ $note }}</span>
    @endif
</form>
