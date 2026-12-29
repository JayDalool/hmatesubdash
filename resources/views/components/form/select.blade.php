@aware(['name', 'id' => null, 'help' => null])

{{-- A select inside x-form.field, which gives it its name, id and descriptions; the options go in the slot. --}}
@php
    $id ??= $name;
    $invalid = $errors->has($name);
    $describedBy = trim(($help ? "{$id}-help " : '') . ($invalid ? "{$id}-error" : ''));
@endphp
<select id="{{ $id }}" name="{{ $name }}"
        @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
        @if($invalid) aria-invalid="true" @endif
        {{ $attributes->class([
            'block h-9 w-full rounded-lg py-0 pl-2.5 pr-8 text-sm text-gray-900',
            $invalid ? 'border-[#dc3c3d] ring-1 ring-[#dc3c3d] focus:border-[#dc3c3d] focus:ring-[#dc3c3d]' : 'border-black/[.14] focus:border-blue-600 focus:ring-blue-600',
        ]) }}>
    {{ $slot }}
</select>
