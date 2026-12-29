{{-- Add backup and Edit backup. The current status is asked only when adding: after that it comes from
     recorded results. The branch and installation lists follow the chosen client (Alpine). --}}
@php
    $editing = $target->exists;
    // A tampered request can post a list (client_id[]=1); old() gives it back, and it is no id.
    $oldStr = fn (string $key, $default = null) => is_scalar($v = old($key, $default)) ? (string) $v : '';
    $clientId = $oldStr('client_id', $target->client_id);
    $fields = [
        'client_id' => 'Client', 'branch_id' => 'Branch', 'installation_id' => 'Installation',
        'name' => 'Name', 'type' => 'Type', 'schedule' => 'Schedule', 'expected_every_hours' => 'Expected every (hours)', 'status' => 'Current status',
        'location' => 'Storage location', 'capacity_gb' => 'Capacity (GB)', 'configuration' => 'Configuration', 'notes' => 'Notes',
    ];
@endphp
<x-app-layout>
    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        <x-flash :with-errors="false" />

        <div>
            <nav aria-label="Breadcrumb" class="mb-1.5 text-[13px] text-gray-600">
                <a href="{{ route('backups.index') }}" class="hover:underline">Backups</a> /
                @if($editing)
                    <a href="{{ route('backups.show', $target) }}" class="hover:underline">{{ $target->name }}</a> /
                    <span aria-current="page">Edit</span>
                @else
                    <span aria-current="page">Add backup</span>
                @endif
            </nav>
            <h1 class="text-[22px] font-semibold tracking-tight">{{ $editing ? 'Edit ' . $target->name : 'Add backup' }}</h1>
        </div>

        <div class="max-w-[760px] space-y-4">
            <x-form.errors subject="backup" :fields="$fields" />

            <form method="POST" action="{{ $editing ? route('backups.update', $target) : route('backups.store') }}"
                  class="rounded-[10px] border border-black/[.08] bg-white"
                  x-data="{ clientId: @js($clientId), branches: @js($branches), installations: @js($installations) }">
                @csrf
                @if($editing)
                    @method('PUT')
                @endif

                <x-form.section title="Client" description="Whose backup this is.">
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
                                <option :value="b.id" x-text="b.name" :selected="String(b.id) === @js($oldStr('branch_id', $target->branch_id))"></option>
                            </template>
                        </x-form.select>
                    </x-form.field>

                    <x-form.field name="installation_id" label="Installation" optional help="The H-Mate installation that reports this backup, if any.">
                        <x-form.select>
                            <option value="">None</option>
                            <template x-for="i in installations.filter(i => String(i.client_id) === clientId)" :key="i.id">
                                <option :value="i.id" x-text="i.name" :selected="String(i.id) === @js($oldStr('installation_id', $target->installation_id))"></option>
                            </template>
                        </x-form.select>
                    </x-form.field>
                </x-form.section>

                <x-form.section title="Backup">
                    <x-form.field name="name" label="Name" help="Installations report backups by name, so each name is used once per installation.">
                        <x-form.input type="text" :value="old('name', $target->name)" placeholder="e.g. Nightly database dump" required />
                    </x-form.field>

                    <x-form.field name="type" label="Type">
                        <x-form.select>
                            @foreach(config('backups.types') as $value => $label)
                                <option value="{{ $value }}" @selected(old('type', $target->type) === $value)>{{ $label }}</option>
                            @endforeach
                        </x-form.select>
                    </x-form.field>

                    <x-form.field name="schedule" label="Schedule" optional>
                        <x-form.input type="text" :value="old('schedule', $target->schedule)" placeholder="e.g. Daily 02:00" />
                    </x-form.field>

                    <x-form.field name="expected_every_hours" label="Expected every (hours)"
                                  :help="'Out of date when the last success is older than this plus ' . config('backups.grace_hours') . ' hours.'">
                        <x-form.input type="number" min="1" :value="old('expected_every_hours', $target->expected_every_hours)" required />
                    </x-form.field>

                    @unless($editing)
                        <x-form.field name="status" label="Current status" help="Recorded as the first result.">
                            <x-form.select>
                                @foreach(config('backups.statuses') as $value => $label)
                                    <option value="{{ $value }}" @selected(old('status', 'pending') === $value)>{{ $label }}</option>
                                @endforeach
                            </x-form.select>
                        </x-form.field>
                    @endunless
                </x-form.section>

                <x-form.section title="Details" optional>
                    <x-form.field name="location" label="Storage location">
                        <x-form.input type="text" :value="old('location', $target->location)" />
                    </x-form.field>

                    <x-form.field name="capacity_gb" label="Capacity (GB)">
                        <x-form.input type="number" min="0" :value="old('capacity_gb', $target->capacity_gb)" />
                    </x-form.field>

                    <x-form.field name="configuration" label="Configuration" full>
                        <x-form.textarea rows="3" :value="old('configuration', $target->configuration)" />
                    </x-form.field>

                    <x-form.field name="notes" label="Notes" full>
                        <x-form.textarea rows="3" :value="old('notes', $target->notes)" />
                    </x-form.field>
                </x-form.section>

                <x-form.footer :cancel="$editing ? route('backups.show', $target) : route('backups.index')"
                               :submit="$editing ? 'Save changes' : 'Save backup'"
                               :note="$editing ? 'Changes are logged with your name.' : 'The backup is logged with your name.'" />
            </form>
        </div>
    </div>
</x-app-layout>
