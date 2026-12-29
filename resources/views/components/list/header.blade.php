@props(['title', 'count' => null])

{{-- List page title with its one-line count; the actions slot holds the page's primary button. --}}
<div class="flex flex-wrap items-end gap-4">
    <div class="min-w-0">
        <h1 class="text-[22px] font-semibold tracking-tight">{{ $title }}</h1>
        @if($count !== null)
            <p class="mt-0.5 text-[13px] text-gray-600">{{ $count }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="flex w-full gap-2 sm:ml-auto sm:w-auto [&>*]:flex-1 sm:[&>*]:flex-none">{{ $actions }}</div>
    @endisset
</div>
