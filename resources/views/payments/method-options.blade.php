{{-- Options for a payment's method select. $current: the stored method when editing. A stored
     value that is not in the list (older entries used "bank") stays selected, so saving an edit
     never changes the method by itself. --}}
@php($current = $current ?? null)
<option value="">{{ $blank ?? 'No method' }}</option>
@if($current !== null && $current !== '' && ! array_key_exists($current, \App\Models\Payment::METHODS))
    <option value="{{ $current }}" selected>{{ ucfirst($current) }}</option>
@endif
@foreach(\App\Models\Payment::METHODS as $value => $label)
    <option value="{{ $value }}" @selected($current === $value)>{{ $label }}</option>
@endforeach
