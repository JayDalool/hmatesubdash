@php $editing = $installation->exists; @endphp
<x-page eyebrow="Support" :title="$editing ? 'Edit ' . $installation->name : 'Add installation'" :subtitle="$editing ? null : 'An API key and webhook secret are created when you save. They are shown once.'">
    <form method="POST" action="{{ $editing ? route('installations.update', $installation) : route('installations.store') }}" class="form-card grid grid-cols-1 md:grid-cols-12 gap-4"
          x-data="{ clientId: @js((string) old('client_id', $installation->client_id)), branches: @js($branches) }">
        @csrf
        @if($editing) @method('PUT') @endif
        <div class="md:col-span-6">
            <label class="form-label" for="name">Name</label>
            <input id="name" type="text" name="name" value="{{ old('name', $installation->name) }}" class="input" placeholder="e.g. Main clinic H-Mate" required>
        </div>
        <div class="md:col-span-6">
            <label class="form-label" for="instance_id">Installation id (as H-Mate knows it)</label>
            <input id="instance_id" type="text" name="instance_id" value="{{ old('instance_id', $installation->instance_id) }}" class="input" required>
        </div>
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
                    <option :value="b.id" x-text="b.name" :selected="String(b.id) === @js((string) old('branch_id', $installation->branch_id))"></option>
                </template>
            </select>
        </div>
        <div class="md:col-span-4">
            <label class="form-label" for="product_id">Product</label>
            <select id="product_id" name="product_id" class="input">
                <option value="">—</option>
                @foreach($products as $product)
                    <option value="{{ $product->id }}" @selected(old('product_id', $installation->product_id) == $product->id)>{{ $product->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-9">
            <label class="form-label" for="webhook_url">Webhook URL (on the customer's tunnel address)</label>
            <input id="webhook_url" type="url" name="webhook_url" value="{{ old('webhook_url', $installation->webhook_url) }}" class="input" placeholder="https://customer.example.com/api/hub/webhook">
        </div>
        <div class="md:col-span-3">
            <label class="form-label" for="status">Status</label>
            <select id="status" name="status" class="input">
                <option value="active" @selected(old('status', $installation->status) === 'active')>Active</option>
                <option value="retired" @selected(old('status', $installation->status) === 'retired')>Retired (key stops working)</option>
            </select>
        </div>
        <div class="md:col-span-12">
            <label class="form-label" for="notes">Notes</label>
            <textarea id="notes" name="notes" rows="3" class="textarea-modern">{{ old('notes', $installation->notes) }}</textarea>
        </div>

        <div class="md:col-span-12 pt-2 border-t border-slate-200">
            <h2 class="text-lg font-semibold text-slate-900">Server profile</h2>
            <p class="text-sm text-slate-500">Do not put passwords here. Use the credential vault.</p>
        </div>
        <div class="md:col-span-3">
            <label class="form-label" for="environment">Environment</label>
            <select id="environment" name="environment" class="input">
                @foreach(['production' => 'Production', 'test' => 'Test', 'training' => 'Training'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('environment', $installation->environment ?? 'production') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-3">
            <label class="form-label" for="hosting">Hosting</label>
            <select id="hosting" name="hosting" class="input">
                <option value="">—</option>
                @foreach(['on_premise' => 'On premise', 'cloud' => 'Cloud', 'other' => 'Other'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('hosting', $installation->hosting) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        @foreach([
            'server_name' => ['Server name', 3], 'operating_system' => ['Operating system', 3],
            'cpu' => ['CPU', 3], 'ram_gb' => ['RAM (GB)', 2], 'disk_gb' => ['Disk (GB)', 2], 'app_version' => ['H-Mate version', 2],
            'database_engine' => ['Database', 3], 'tailscale_name' => ['Tailscale machine name', 4], 'tunnel_hostname' => ['Tunnel hostname', 4],
        ] as $field => [$label, $span])
            <div class="md:col-span-{{ $span }}">
                <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                <input id="{{ $field }}" type="{{ in_array($field, ['ram_gb', 'disk_gb']) ? 'number' : 'text' }}" name="{{ $field }}" value="{{ old($field, $installation->{$field}) }}" class="input">
            </div>
        @endforeach
        <div class="md:col-span-12">
            <label class="form-label" for="technical_notes">Technical notes</label>
            <textarea id="technical_notes" name="technical_notes" rows="4" class="textarea-modern">{{ old('technical_notes', $installation->technical_notes) }}</textarea>
        </div>
        <div class="md:col-span-12 flex justify-end gap-3">
            <a href="{{ $editing ? route('installations.show', $installation) : route('installations.index') }}" class="btn-secondary">Cancel</a>
            <button class="btn-primary">{{ $editing ? 'Save' : 'Create installation' }}</button>
        </div>
    </form>
</x-page>
