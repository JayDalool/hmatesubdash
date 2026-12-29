{{-- Add credential and Edit credential. The secret is never put back in the page, not even after a refused
     save; on the edit page an empty secret keeps the stored one (VaultController::update). The branch and
     installation lists follow the chosen client (Alpine). --}}
@php
    $editing = $credential->exists;
    // A tampered request can post a list (client_id[]=1); old() gives it back, and it is no id.
    $oldStr = fn (string $key, $default = null) => is_scalar($v = old($key, $default)) ? (string) $v : '';
    $clientId = $oldStr('client_id', $credential->client_id);
    $fields = [
        'client_id' => 'Client', 'branch_id' => 'Branch', 'installation_id' => 'Installation',
        'label' => 'Label', 'kind' => 'Kind', 'username' => 'Username', 'host' => 'Host / URL', 'notes' => 'Notes',
        'secret' => $editing ? 'New secret' : 'Secret',
    ];
@endphp
<x-app-layout>
    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        <x-flash :with-errors="false" />

        <div>
            <nav aria-label="Breadcrumb" class="mb-1.5 text-[13px] text-gray-600">
                <a href="{{ route('vault.index') }}" class="hover:underline">Credential vault</a> /
                <span aria-current="page">{{ $editing ? $credential->label : 'Add credential' }}</span>
            </nav>
            <h1 class="text-[22px] font-semibold tracking-tight">{{ $editing ? 'Edit ' . $credential->label : 'Add credential' }}</h1>
            <p class="mt-0.5 text-[13px] text-gray-600">The secret is encrypted when saved.</p>
        </div>

        <div class="max-w-[760px] space-y-4">
            <x-form.errors subject="credential" :fields="$fields" />

            <form method="POST" action="{{ $editing ? route('vault.update', $credential) : route('vault.store') }}" autocomplete="off"
                  class="rounded-[10px] border border-black/[.08] bg-white"
                  x-data="{ clientId: @js($clientId), branches: @js($branches), installations: @js($installations) }">
                @csrf
                @if($editing)
                    @method('PUT')
                @endif

                <x-form.section title="Client" description="Whose credential this is.">
                    <x-form.field name="client_id" label="Client">
                        <x-form.select x-model="clientId" required>
                            <option value="">Choose…</option>
                            @foreach($clients as $client)
                                <option value="{{ $client->id }}" @selected($clientId === (string) $client->id)>{{ $client->name }}</option>
                            @endforeach
                        </x-form.select>
                    </x-form.field>

                    <x-form.field name="branch_id" label="Branch" optional>
                        <x-form.select>
                            <option value="">Whole client</option>
                            <template x-for="b in branches.filter(b => String(b.client_id) === clientId)" :key="b.id">
                                <option :value="b.id" x-text="b.name" :selected="String(b.id) === @js($oldStr('branch_id', $credential->branch_id))"></option>
                            </template>
                        </x-form.select>
                    </x-form.field>

                    <x-form.field name="installation_id" label="Installation" optional>
                        <x-form.select>
                            <option value="">None</option>
                            <template x-for="i in installations.filter(i => String(i.client_id) === clientId)" :key="i.id">
                                <option :value="i.id" x-text="i.name" :selected="String(i.id) === @js($oldStr('installation_id', $credential->installation_id))"></option>
                            </template>
                        </x-form.select>
                    </x-form.field>
                </x-form.section>

                <x-form.section title="Credential">
                    <x-form.field name="label" label="Label">
                        <x-form.input type="text" :value="old('label', $credential->label)" placeholder="e.g. Server administrator" required />
                    </x-form.field>

                    <x-form.field name="kind" label="Kind">
                        <x-form.select>
                            @foreach(\App\Models\VaultCredential::KINDS as $value => $label)
                                <option value="{{ $value }}" @selected(old('kind', $credential->kind) === $value)>{{ $label }}</option>
                            @endforeach
                        </x-form.select>
                    </x-form.field>

                    <x-form.field name="username" label="Username" optional>
                        <x-form.input type="text" :value="old('username', $credential->username)" autocomplete="off" />
                    </x-form.field>

                    <x-form.field name="host" label="Host / URL" optional>
                        <x-form.input type="text" :value="old('host', $credential->host)" />
                    </x-form.field>

                    <x-form.field name="notes" label="Notes" optional full help="Not encrypted: keep secrets out of the notes.">
                        <x-form.textarea rows="3" :value="old('notes', $credential->notes)" />
                    </x-form.field>
                </x-form.section>

                {{-- No value attribute: the stored secret, or one typed before a refused save, is never sent to the browser. --}}
                <x-form.section title="Secret">
                    @if($editing)
                        <x-form.field name="secret" label="New secret" optional help="Leave empty to keep the current one.">
                            <x-form.input type="password" autocomplete="new-password" />
                        </x-form.field>
                    @else
                        <x-form.field name="secret" label="Secret" help="The password, key or token.">
                            <x-form.input type="password" autocomplete="new-password" required />
                        </x-form.field>
                    @endif
                </x-form.section>

                <x-form.footer :cancel="route('vault.index')" :submit="$editing ? 'Save changes' : 'Save credential'"
                               :note="$editing ? 'Changes are logged with your name.' : 'The credential is logged with your name.'" />
            </form>

            @if($editing)
                <section class="rounded-[10px] border border-black/[.08] bg-white px-4 py-4 sm:px-5 sm:py-[18px]" aria-labelledby="delete-credential-heading">
                    <h2 id="delete-credential-heading" class="text-sm font-semibold">Delete credential</h2>
                    <p class="mt-0.5 text-[13px] text-gray-600">The stored secret is deleted with it. The deletion is logged.</p>
                    <form id="delete-credential" method="POST" action="{{ route('vault.destroy', $credential) }}" class="mt-3" onsubmit="return confirm('Delete this credential?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn-danger btn-sm">Delete credential</button>
                    </form>
                </section>
            @endif
        </div>
    </div>
</x-app-layout>
