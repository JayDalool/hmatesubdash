@props(['title', 'description' => null, 'optional' => false])

{{-- One group of fields in a form card: a title, an optional line about the group, and its fields in
     two columns (one on phones). --}}
<div {{ $attributes->class('border-t border-black/[.08] px-4 py-4 first-of-type:border-t-0 sm:px-5 sm:py-[18px]') }}>
    <h2 class="text-sm font-semibold">
        {{ $title }}@if($optional)<span class="ml-1.5 text-xs font-normal text-gray-500">optional</span>@endif
    </h2>
    @if($description)
        <p class="mt-0.5 text-[13px] text-gray-600">{{ $description }}</p>
    @endif
    <div class="{{ $description ? 'mt-3.5' : 'mt-3' }} grid grid-cols-1 gap-x-4 gap-y-3.5 sm:grid-cols-2">
        {{ $slot }}
    </div>
</div>
