@props(['withErrors' => true])

{{-- Result of the last action: what a redirect put in the session, including the validation
     errors of a refused form. The client page holds several forms and showed none of these.
     :with-errors="false" on a page whose forms show their own errors (x-form.errors). --}}
@if(session('success'))
    <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700" role="status">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700" role="alert">{{ session('error') }}</div>
@endif
@if($withErrors && $errors->any())
    <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700" role="alert">
        <ul class="list-disc pl-5 space-y-1">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif
