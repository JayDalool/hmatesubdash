@php $editing = $target->exists; @endphp
<x-page eyebrow="Backups" :title="$editing ? 'Edit ' . $target->name : 'Add backup'">
    <form method="POST" action="{{ $editing ? route('backups.update', $target) : route('backups.store') }}" class="form-card grid grid-cols-1 md:grid-cols-12 gap-4"
          x-data="{ clientId: @js((string) old('client_id', $target->client_id)), branches: @js($branches), installations: @js($installations) }">
        @csrf
        @if($editing) @method('PUT') @endif
        <div class="md:col-span-4">
            <label class="form-label" for="client_id">Client</label>
            <select id="client_id" name="client_id" class="input" x-model="clientId" required>
                <option value="">Choose…</option>
                @foreach($clients as $client)
                    <option value="{{ $client->id }}">{{ $client->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-4">
            <label class="form-label" for="branch_id">Branch</label>
            <select id="branch_id" name="branch_id" class="input">
                <option value="">Whole client</option>
                <template x-for="b in branches.filter(b => String(b.client_id) === clientId)" :key="b.id">
                    <option :value="b.id" x-text="b.name" :selected="String(b.id) === @js((string) old('branch_id', $target->branch_id))"></option>
                </template>
            </select>
        </div>
        <div class="md:col-span-4">
            <label class="form-label" for="installation_id">Installation</label>
            <select id="installation_id" name="installation_id" class="input">
                <option value="">—</option>
                <template x-for="i in installations.filter(i => String(i.client_id) === clientId)" :key="i.id">
                    <option :value="i.id" x-text="i.name" :selected="String(i.id) === @js((string) old('installation_id', $target->installation_id))"></option>
                </template>
            </select>
        </div>
        <div class="md:col-span-5">
            <label class="form-label" for="name">Name</label>
            <input id="name" type="text" name="name" value="{{ old('name', $target->name) }}" class="input" placeholder="e.g. Nightly database dump" required>
        </div>
        <div class="md:col-span-3">
            <label class="form-label" for="type">Type</label>
            <select id="type" name="type" class="input">
                @foreach(config('backups.types') as $value => $label)
                    <option value="{{ $value }}" @selected(old('type', $target->type) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-4">
            <label class="form-label" for="schedule">Schedule</label>
            <input id="schedule" type="text" name="schedule" value="{{ old('schedule', $target->schedule) }}" class="input" placeholder="e.g. Daily 02:00">
        </div>
        <div class="md:col-span-3">
            <label class="form-label" for="expected_every_hours">Expected every (hours)</label>
            <input id="expected_every_hours" type="number" min="1" name="expected_every_hours" value="{{ old('expected_every_hours', $target->expected_every_hours) }}" class="input" required>
        </div>
        <div class="md:col-span-6">
            <label class="form-label" for="location">Storage location</label>
            <input id="location" type="text" name="location" value="{{ old('location', $target->location) }}" class="input">
        </div>
        <div class="md:col-span-3">
            <label class="form-label" for="capacity_gb">Capacity (GB)</label>
            <input id="capacity_gb" type="number" min="0" name="capacity_gb" value="{{ old('capacity_gb', $target->capacity_gb) }}" class="input">
        </div>
        @unless($editing)
            <div class="md:col-span-4">
                <label class="form-label" for="status">Current status</label>
                <select id="status" name="status" class="input">
                    @foreach(config('backups.statuses') as $value => $label)
                        <option value="{{ $value }}" @selected(old('status', 'pending') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        @endunless
        <div class="md:col-span-12">
            <label class="form-label" for="configuration">Configuration</label>
            <textarea id="configuration" name="configuration" rows="3" class="textarea-modern">{{ old('configuration', $target->configuration) }}</textarea>
        </div>
        <div class="md:col-span-12">
            <label class="form-label" for="notes">Notes</label>
            <textarea id="notes" name="notes" rows="3" class="textarea-modern">{{ old('notes', $target->notes) }}</textarea>
        </div>
        <div class="md:col-span-12 flex justify-end gap-3">
            <a href="{{ $editing ? route('backups.show', $target) : route('backups.index') }}" class="btn-secondary">Cancel</a>
            <button class="btn-primary">Save</button>
        </div>
    </form>
</x-page>
