@props(['name', 'label', 'id' => null, 'optional' => false, 'help' => null, 'full' => false, 'group' => false])

{{-- A labelled field: label (with "optional"), the control in the slot, help text and the field's error.
     x-form.input, x-form.select and x-form.textarea in the slot take the name from here and point
     aria-describedby at the help (#id-help) and error (#id-error), with aria-invalid on an error.
     $id defaults to the name. $group: the control is a group of radios, labelled by #id-label. --}}
@php
    $id ??= $name;
    $error = $errors->first($name);
    $labelClass = 'mb-1.5 flex items-baseline gap-1.5 text-[13px] font-medium text-gray-900';
@endphp
<div {{ $attributes->class(['min-w-0', 'sm:col-span-2' => $full]) }}>
    @if($group)
        <span id="{{ $id }}-label" class="{{ $labelClass }}">{{ $label }}@if($optional)<span class="text-xs font-normal text-gray-500">optional</span>@endif</span>
    @else
        <label for="{{ $id }}" class="{{ $labelClass }}">{{ $label }}@if($optional)<span class="text-xs font-normal text-gray-500">optional</span>@endif</label>
    @endif
    {{ $slot }}
    @if($help)
        <p id="{{ $id }}-help" class="mt-1 text-xs text-gray-600">{{ $help }}</p>
    @endif
    @if($error)
        <p id="{{ $id }}-error" class="mt-1 flex items-start gap-1 text-xs font-medium text-[#a32222]">
            <x-heroicon-m-exclamation-circle class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true" />{{ $error }}
        </p>
    @endif
</div>
