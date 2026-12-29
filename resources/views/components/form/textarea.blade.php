@aware(['name', 'id' => null, 'help' => null])
@props(['value' => null])

{{-- A textarea inside x-form.field, which gives it its name, id and descriptions. --}}
@php
    $id ??= $name;
    // A tampered request can post a list (body[]=x); old() then gives the list back, which is no text to show.
    $value = is_array($value) ? null : $value;
    $invalid = $errors->has($name);
    $describedBy = trim(($help ? "{$id}-help " : '') . ($invalid ? "{$id}-error" : ''));
@endphp
<textarea id="{{ $id }}" name="{{ $name }}"
          @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
          @if($invalid) aria-invalid="true" @endif
          {{ $attributes->class([
              'block min-h-[76px] w-full rounded-lg px-2.5 py-2 text-sm text-gray-900 placeholder:text-gray-400',
              $invalid ? 'border-[#dc3c3d] ring-1 ring-[#dc3c3d] focus:border-[#dc3c3d] focus:ring-[#dc3c3d]' : 'border-black/[.14] focus:border-blue-600 focus:ring-blue-600',
          ]) }}>{{ $value }}</textarea>
