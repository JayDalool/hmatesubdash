@props(['cancel', 'submit', 'note' => null])

{{-- The bottom of a form card: an optional note on the left (wide screens), Cancel and the primary button. --}}
<div class="flex items-center justify-end gap-2 rounded-b-[10px] border-t border-black/[.08] bg-[#fbfbfc] px-4 py-3 sm:px-5 sm:py-3.5">
    @if($note)
        <span class="mr-auto hidden text-xs text-gray-600 sm:inline">{{ $note }}</span>
    @endif
    <a href="{{ $cancel }}" class="btn-secondary">Cancel</a>
    <button type="submit" class="btn-primary">{{ $submit }}</button>
</div>
