{{-- The error of one field of a quotation line ($i, $field), as x-form.field shows it. --}}
@if($message = $errors->first("items.{$i}.{$field}"))
    <p id="items.{{ $i }}.{{ $field }}-error" class="mt-1 flex items-start gap-1 text-xs font-medium text-[#a32222]">
        <x-heroicon-m-exclamation-circle class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true" />{{ $message }}
    </p>
@endif
