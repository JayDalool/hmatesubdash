{{-- Add installation and Edit installation. InstallationController::store issues the API key and webhook
     secret and the installation page shows them once; this form never shows either. The branch list
     follows the chosen client (Alpine). --}}
@php
    $editing = $installation->exists;
    // A tampered array value must not break the form; treat it as empty.
    $oldStr = fn (string $key, $default = null) => is_scalar($v = old($key, $default)) ? (string) $v : '';
    $clientId = $oldStr('client_id', $installation->client_id);
    $profile = [
        'server_name' => 'Server name', 'operating_system' => 'Operating system', 'cpu' => 'CPU', 'ram_gb' => 'RAM (GB)',
        'disk_gb' => 'Disk (GB)', 'app_version' => 'H-Mate version', 'database_engine' => 'Database',
        'tailscale_name' => 'Tailscale machine name', 'tunnel_hostname' => 'Tunnel hostname',
    ];
    $fields = [
        'name' => 'Name', 'instance_id' => 'Installation id', 'status' => 'Status', 'product_id' => 'Product', 'notes' => 'Notes',
        'client_id' => 'Client', 'branch_id' => 'Branch', 'webhook_url' => 'Webhook URL', 'environment' => 'Environment', 'hosting' => 'Hosting',
    ] + $profile + ['technical_notes' => 'Technical notes'];
@endphp
<x-app-layout>
    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        <x-flash :with-errors="false" />

        <div>
            <nav aria-label="Breadcrumb" class="mb-1.5 text-[13px] text-gray-600">
                <a href="{{ route('installations.index') }}" class="hover:underline">H-Mate installations</a> /
                @if($editing)
                    <a href="{{ route('installations.show', $installation) }}" class="hover:underline">{{ $installation->name }}</a> /
                    <span aria-current="page">Edit</span>
                @else
                    <span aria-current="page">Add installation</span>
                @endif
            </nav>
            <h1 class="text-[22px] font-semibold tracking-tight">{{ $editing ? 'Edit ' . $installation->name : 'Add installation' }}</h1>
            @unless($editing)
                <p class="mt-0.5 text-[13px] text-gray-600">An API key and webhook secret are created when you save. They are shown once.</p>
            @endunless
        </div>

        <div class="max-w-[760px] space-y-4">
            <x-form.errors subject="installation" :fields="$fields" />

            <form method="POST" action="{{ $editing ? route('installations.update', $installation) : route('installations.store') }}"
                  class="rounded-[10px] border border-black/[.08] bg-white"
                  x-data="{ clientId: @js($clientId), branches: @js($branches) }">
                @csrf
                @if($editing)
                    @method('PUT')
                @endif

                <x-form.section title="Installation">
                    <x-form.field name="name" label="Name">
                        <x-form.input type="text" :value="old('name', $installation->name)" placeholder="e.g. Main clinic H-Mate" required />
                    </x-form.field>

                    <x-form.field name="instance_id" label="Installation id" help="As H-Mate knows it.">
                        <x-form.input type="text" :value="old('instance_id', $installation->instance_id)" required />
                    </x-form.field>

                    <x-form.field name="status" label="Status">
                        <x-form.select>
                            <option value="active" @selected(old('status', $installation->status) === 'active')>Active</option>
                            <option value="retired" @selected(old('status', $installation->status) === 'retired')>Retired (key stops working)</option>
                        </x-form.select>
                    </x-form.field>

                    <x-form.field name="product_id" label="Product" optional>
                        <x-form.select>
                            <option value="">None</option>
                            @foreach($products as $product)
                                <option value="{{ $product->id }}" @selected($oldStr('product_id', $installation->product_id) === (string) $product->id)>{{ $product->name }}</option>
                            @endforeach
                        </x-form.select>
                    </x-form.field>

                    <x-form.field name="notes" label="Notes" optional full>
                        <x-form.textarea rows="3" :value="old('notes', $installation->notes)" />
                    </x-form.field>
                </x-form.section>

                <x-form.section title="Client" description="Who the installation belongs to.">
                    <x-form.field name="client_id" label="Client">
                        <x-form.select x-model="clientId" required>
                            <option value="">Choose…</option>
                            @foreach($clients as $client)
                                <option value="{{ $client->id }}" @selected($clientId === (string) $client->id)>{{ $client->name }}</option>
                            @endforeach
                        </x-form.select>
                    </x-form.field>

                    <x-form.field name="branch_id" label="Branch" optional help="Lists the chosen client's branches.">
                        <x-form.select>
                            <option value="">Whole client</option>
                            <template x-for="b in branches.filter(b => String(b.client_id) === clientId)" :key="b.id">
                                <option :value="b.id" x-text="b.name" :selected="String(b.id) === @js($oldStr('branch_id', $installation->branch_id))"></option>
                            </template>
                        </x-form.select>
                    </x-form.field>
                </x-form.section>

                <x-form.section title="Webhook" optional>
                    <x-form.field name="webhook_url" label="Webhook URL" full help="On the customer's tunnel address. Ticket replies and status changes are sent here.">
                        <x-form.input type="url" :value="old('webhook_url', $installation->webhook_url)" placeholder="https://customer.example.com/api/hub/webhook" />
                    </x-form.field>
                </x-form.section>

                <x-form.section title="Server profile" optional description="Do not put passwords here. Use the credential vault.">
                    <x-form.field name="environment" label="Environment">
                        <x-form.select>
                            @foreach(['production' => 'Production', 'test' => 'Test', 'training' => 'Training'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('environment', $installation->environment ?? 'production') === $value)>{{ $label }}</option>
                            @endforeach
                        </x-form.select>
                    </x-form.field>

                    <x-form.field name="hosting" label="Hosting">
                        <x-form.select>
                            <option value="">Not set</option>
                            @foreach(['on_premise' => 'On premise', 'cloud' => 'Cloud', 'other' => 'Other'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('hosting', $installation->hosting) === $value)>{{ $label }}</option>
                            @endforeach
                        </x-form.select>
                    </x-form.field>

                    @foreach($profile as $field => $label)
                        <x-form.field :name="$field" :label="$label">
                            <x-form.input :type="in_array($field, ['ram_gb', 'disk_gb']) ? 'number' : 'text'" :value="old($field, $installation->{$field})" />
                        </x-form.field>
                    @endforeach

                    <x-form.field name="technical_notes" label="Technical notes" full>
                        <x-form.textarea rows="4" :value="old('technical_notes', $installation->technical_notes)" />
                    </x-form.field>
                </x-form.section>

                <x-form.footer :cancel="$editing ? route('installations.show', $installation) : route('installations.index')"
                               :submit="$editing ? 'Save changes' : 'Create installation'"
                               :note="$editing ? 'Changes are logged with your name.' : 'The installation is logged with your name.'" />
            </form>
        </div>
    </div>
</x-app-layout>
