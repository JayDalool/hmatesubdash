{{-- $owner: the record; $type: clients | contracts | quotations; $canEdit: bool; $compact: the client
     page's card style (the quotation and contract pages keep the older one until they are restyled) --}}
@php($compact = $compact ?? false)
<section class="{{ $compact ? 'min-w-0 rounded-[10px] border border-black/[.08] bg-white px-4 py-4 sm:px-[18px] space-y-3' : 'bg-white rounded-2xl shadow-sm border border-slate-200 p-5 space-y-4' }}">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <h2 class="{{ $compact ? 'text-sm font-semibold' : 'text-lg font-semibold text-slate-900' }}">Attachments</h2>
        @if($canEdit)
            <form method="POST" action="{{ route('attachments.store', [$type, $owner->id]) }}" enctype="multipart/form-data" class="flex flex-col sm:flex-row gap-2 sm:items-center">
                @csrf
                <input type="file" name="file" required aria-label="File to attach" class="text-sm{{ $compact ? ' text-gray-600 file:mr-3 file:rounded-md file:border file:border-black/[.12] file:bg-white file:px-3 file:py-1.5 file:text-[13px] file:font-medium file:text-gray-800 hover:file:bg-gray-50' : '' }}" accept=".{{ implode(',.', config('commercial.attachment_types')) }}">
                <button class="btn-secondary{{ $compact ? ' btn-sm' : '' }}">Upload</button>
            </form>
        @endif
    </div>
    <p class="text-xs text-slate-500">Up to {{ intdiv(config('commercial.attachment_max_kb'), 1024) }} MB: {{ strtoupper(implode(', ', config('commercial.attachment_types'))) }}.</p>
    @if($owner->attachments->isEmpty())
        <p class="text-sm text-slate-500">No files attached.</p>
    @else
        <ul class="divide-y divide-slate-100">
            @foreach($owner->attachments as $attachment)
                <li class="py-2 flex items-center justify-between gap-3 text-sm">
                    <div class="min-w-0">
                        <a href="{{ route('attachments.download', $attachment) }}" class="text-blue-700 hover:underline break-all">{{ $attachment->original_name }}</a>
                        <span class="text-slate-400">· {{ number_format($attachment->size / 1024, 0) }} KB · {{ $attachment->created_at?->format('Y-m-d') }}{{ $attachment->uploadedBy ? ' · ' . $attachment->uploadedBy->name : '' }}</span>
                    </div>
                    @if($canEdit)
                        <form method="POST" action="{{ route('attachments.destroy', $attachment) }}" onsubmit="return confirm('Remove this file?')">
                            @csrf @method('DELETE')
                            <button class="text-rose-600 hover:underline">Remove</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</section>
