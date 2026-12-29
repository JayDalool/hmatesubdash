@props(['subject', 'fields' => [], 'keys' => null])

{{-- Shown above a refused form: "The <subject> was not saved." with a link to each field in error and the
     message of any other error. $fields: field name => label; the link goes to the control with that id.
     $keys: the error keys this summary covers (all by default), for a page with two forms. Focus moves
     here, so a keyboard or screen reader user starts at the summary. --}}
@php
    $messages = collect($errors->getMessages());
    if ($keys !== null) {
        $messages = $messages->only($keys);
    }
    $named = collect($fields)->filter(fn ($label, $name) => $messages->has($name));
    $others = $messages->except(array_keys($fields))->flatten();
@endphp
@if($messages->isNotEmpty())
    <div role="alert" tabindex="-1" x-data x-init="$el.focus()"
         class="flex items-start gap-2.5 rounded-lg bg-[#fdecec] px-3 py-2.5 text-[13px] text-[#a32222] focus:outline-none">
        <x-heroicon-o-exclamation-circle class="mt-px h-4 w-4 shrink-0" aria-hidden="true" />
        <div>
            <b class="font-semibold">The {{ $subject }} was not saved.</b>
            @if($named->isNotEmpty())
                @foreach($named as $name => $label)
                    <a href="#{{ $name }}" class="underline" onclick="var f = document.getElementById(@js($name)); if (f) { event.preventDefault(); f.focus(); }">{{ $label }}</a>{{ $loop->remaining > 1 ? ',' : ($loop->remaining === 1 ? ' and' : '') }}
                @endforeach
                {{ $named->count() === 1 ? 'needs' : 'need' }} fixing.
            @endif
            @foreach($others as $message)
                {{ $message }}
            @endforeach
        </div>
    </div>
@endif
