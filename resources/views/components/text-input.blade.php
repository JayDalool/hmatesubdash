@props(['disabled' => false])
@php
    // A tampered request can post a list (email[]=x); old() then gives the list back, which is no text to show.
    if (is_array($attributes->get('value'))) {
        $attributes = $attributes->except('value');
    }
@endphp

<input @disabled($disabled) {{ $attributes->merge(['class' => 'border-gray-300 focus:border-blue-500 focus:ring-blue-500 rounded-md shadow-sm']) }}>
