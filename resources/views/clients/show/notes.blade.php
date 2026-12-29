{{-- Notes for the team (stored as client notes). Adding, editing and deleting need clients.edit. --}}
<section class="{{ $card }} max-w-[760px]" aria-labelledby="notes-heading">
    <h2 id="notes-heading" class="text-sm font-semibold">Notes</h2>

    @can('clients.edit')
        <form method="POST" action="{{ route('clients.notes.store', $client) }}" class="mb-1.5 mt-2.5">
            @csrf
            <label for="note-new" class="{{ $label }}">Add a note for the team</label>
            <textarea id="note-new" name="note" rows="3" maxlength="1000" class="{{ $input }}">{{ old('_form') === 'note' && is_scalar(old('note')) ? old('note') : '' }}</textarea>
            <input type="hidden" name="_form" value="note">
            <div class="mt-2"><button type="submit" class="btn-primary btn-sm">Save note</button></div>
        </form>
    @endcan

    @forelse($client->notes as $note)
        <div class="border-t border-black/[.08] py-2.5 text-[13px] {{ $loop->first && ! $user->can('clients.edit') ? 'mt-2 border-t-0' : '' }}" x-data="{ editing: false }">
            <div class="mb-0.5 flex flex-wrap items-baseline gap-x-2.5 text-xs text-gray-600">
                <span>{{ $note->user?->name ?? 'Former user' }} · <time datetime="{{ $note->created_at?->toIso8601String() }}">{{ $note->created_at?->format('j M Y, H:i') }}</time></span>
                @can('clients.edit')
                    <span class="ml-auto inline-flex items-center gap-2.5">
                        <button type="button" class="{{ $link }}" @click="editing = ! editing" :aria-expanded="editing.toString()" aria-controls="edit-note-{{ $note->id }}">Edit<span class="sr-only"> note</span></button>
                        <form method="POST" action="{{ route('notes.destroy', $note) }}" onsubmit="return confirm('Delete this note?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="rounded-sm text-[13px] text-[#a32222] hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600">Delete<span class="sr-only"> note</span></button>
                        </form>
                    </span>
                @endcan
            </div>
            <p class="whitespace-pre-line break-words" x-show="! editing">{{ $note->note }}</p>
            @can('clients.edit')
                <form id="edit-note-{{ $note->id }}" method="POST" action="{{ route('notes.update', $note) }}" x-show="editing" x-cloak class="mt-1">
                    @csrf
                    @method('PUT')
                    <textarea name="note" rows="3" maxlength="1000" class="{{ $input }}" aria-label="Note">{{ $note->note }}</textarea>
                    <div class="mt-2 flex gap-2">
                        <button type="submit" class="btn-primary btn-sm">Save</button>
                        <button type="button" class="btn-secondary btn-sm" @click="editing = false">Cancel</button>
                    </div>
                </form>
            @endcan
        </div>
    @empty
        <p class="mt-2 text-[13px] text-gray-600">No notes yet.</p>
    @endforelse
</section>
