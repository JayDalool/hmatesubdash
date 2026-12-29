@props(['colspan', 'clear' => null])

{{-- The row shown when a list has no rows. The slot says why ("No clients match …" or "No clients yet.");
     $clear, when filters are set, links to the list without them. --}}
<tr>
    <td colspan="{{ $colspan }}" data-cell="main" class="!py-8 text-center text-gray-600 max-sm:!text-center">
        {{ $slot }}
        @if($clear)
            <a href="{{ $clear }}" class="ml-1 rounded-sm text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">Clear filters</a>
        @endif
    </td>
</tr>
