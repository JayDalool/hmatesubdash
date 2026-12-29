@props(['name', 'label', 'options', 'value' => null, 'any'])

{{-- A filter for x-list.filters: sends the form when it changes. $options: value => text; $any is the
     empty choice. --}}
<select name="{{ $name }}" aria-label="{{ $label }}" onchange="this.form.requestSubmit()"
        class="h-[34px] rounded-lg border-black/[.14] bg-white py-0 pl-2.5 pr-8 text-sm text-gray-900 focus:border-blue-600 focus:ring-blue-600">
    <option value="">{{ $any }}</option>
    @foreach($options as $key => $text)
        <option value="{{ $key }}" @selected((string) $value === (string) $key)>{{ $text }}</option>
    @endforeach
</select>
