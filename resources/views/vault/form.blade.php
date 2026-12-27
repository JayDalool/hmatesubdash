@php $editing = $credential->exists; @endphp
<x-page eyebrow="Credential vault" :title="$editing ? 'Edit ' . $credential->label : 'Add credential'" subtitle="The secret is encrypted when saved.">
    <form method="POST" action="{{ $editing ? route('vault.update', $credential) : route('vault.store') }}" class="form-card grid grid-cols-1 md:grid-cols-12 gap-4" autocomplete="off"
          x-data="{ clientId: @js((string) old('client_id', $credential->client_id)), branches: @js($branches), installations: @js($installations) }">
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
                    <option :value="b.id" x-text="b.name" :selected="String(b.id) === @js((string) old('branch_id', $credential->branch_id))"></option>
                </template>
            </select>
        </div>
        <div class="md:col-span-4">
            <label class="form-label" for="installation_id">Installation</label>
            <select id="installation_id" name="installation_id" class="input">
                <option value="">—</option>
                <template x-for="i in installations.filter(i => String(i.client_id) === clientId)" :key="i.id">
                    <option :value="i.id" x-text="i.name" :selected="String(i.id) === @js((string) old('installation_id', $credential->installation_id))"></option>
                </template>
            </select>
        </div>
        <div class="md:col-span-6">
            <label class="form-label" for="label">Label</label>
            <input id="label" type="text" name="label" value="{{ old('label', $credential->label) }}" class="input" placeholder="e.g. Server administrator" required>
        </div>
        <div class="md:col-span-6">
            <label class="form-label" for="kind">Kind</label>
            <select id="kind" name="kind" class="input">
                @foreach(\App\Models\VaultCredential::KINDS as $value => $label)
                    <option value="{{ $value }}" @selected(old('kind', $credential->kind) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-6">
            <label class="form-label" for="username">Username</label>
            <input id="username" type="text" name="username" value="{{ old('username', $credential->username) }}" class="input" autocomplete="off">
        </div>
        <div class="md:col-span-6">
            <label class="form-label" for="host">Host / URL</label>
            <input id="host" type="text" name="host" value="{{ old('host', $credential->host) }}" class="input">
        </div>
        <div class="md:col-span-12">
            <label class="form-label" for="secret">{{ $editing ? 'New secret (leave empty to keep the current one)' : 'Password / key' }}</label>
            <input id="secret" type="password" name="secret" class="input" autocomplete="new-password" @required(! $editing)>
        </div>
        <div class="md:col-span-12">
            <label class="form-label" for="notes">Notes (not secret)</label>
            <textarea id="notes" name="notes" rows="3" class="textarea-modern">{{ old('notes', $credential->notes) }}</textarea>
        </div>
        <div class="md:col-span-12 flex justify-between gap-3">
            <div>
                @if($editing)
                    <button form="delete-credential" class="text-sm text-rose-600 hover:underline">Delete credential</button>
                @endif
            </div>
            <div class="flex gap-3">
                <a href="{{ route('vault.index') }}" class="btn-secondary">Cancel</a>
                <button class="btn-primary">Save</button>
            </div>
        </div>
    </form>
    @if($editing)
        <form id="delete-credential" method="POST" action="{{ route('vault.destroy', $credential) }}" onsubmit="return confirm('Delete this credential?')">@csrf @method('DELETE')</form>
    @endif
</x-page>
