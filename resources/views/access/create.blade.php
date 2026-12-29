{{-- Request live access. A link from a ticket fills the customer, branch and installation and sends the
     ticket with the request; a link from a client fills the customer (AccessRequestController::create).
     The branch and installation lists follow the chosen customer (Alpine). --}}
@php
    // A tampered request can post a list (client_id[]=1); old() gives it back, and it is no id.
    $oldStr = fn (string $key, $default = null) => is_scalar($v = old($key, $default)) ? (string) $v : '';
    $clientId = $oldStr('client_id', $access->client_id);
    $fields = [
        'client_id' => 'Customer', 'environment' => 'Environment', 'branch_id' => 'Branch', 'installation_id' => 'Target installation',
        'technician_user_id' => 'Technician', 'requested_minutes' => 'Duration needed', 'reason' => 'Reason', 'scope' => 'Scope',
    ];
@endphp
<x-app-layout>
    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        <x-flash :with-errors="false" />

        <div>
            <nav aria-label="Breadcrumb" class="mb-1.5 text-[13px] text-gray-600">
                <a href="{{ route('access.index') }}" class="hover:underline">Live access</a> / <span aria-current="page">Request access</span>
            </nav>
            <h1 class="text-[22px] font-semibold tracking-tight">Request access</h1>
            <p class="mt-0.5 text-[13px] text-gray-600">A senior administrator approves the request. Access is only for this customer, this task and the approved time.</p>
        </div>

        <div class="max-w-[760px] space-y-4">
            <x-form.errors subject="access request" :fields="$fields" />

            <form method="POST" action="{{ route('access.store') }}" class="rounded-[10px] border border-black/[.08] bg-white"
                  x-data="{ clientId: @js($clientId), branches: @js($branches), installations: @js($installations) }">
                @csrf
                @if($access->ticket_id)<input type="hidden" name="ticket_id" value="{{ $access->ticket_id }}">@endif

                <x-form.section title="Customer" description="Where access is needed.">
                    <x-form.field name="client_id" label="Customer">
                        <x-form.select x-model="clientId" required>
                            <option value="">Choose…</option>
                            @foreach($clients as $client)
                                <option value="{{ $client->id }}" @selected($clientId === (string) $client->id)>{{ $client->name }}</option>
                            @endforeach
                        </x-form.select>
                    </x-form.field>

                    <x-form.field name="environment" label="Environment">
                        <x-form.select>
                            @foreach(['production' => 'Production', 'test' => 'Test', 'training' => 'Training'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('environment', 'production') === $value)>{{ $label }}</option>
                            @endforeach
                        </x-form.select>
                    </x-form.field>

                    <x-form.field name="branch_id" label="Branch" optional>
                        <x-form.select>
                            <option value="">Not set</option>
                            <template x-for="b in branches.filter(b => String(b.client_id) === clientId)" :key="b.id">
                                <option :value="b.id" x-text="b.name" :selected="String(b.id) === @js($oldStr('branch_id', $access->branch_id))"></option>
                            </template>
                        </x-form.select>
                    </x-form.field>

                    <x-form.field name="installation_id" label="Target installation" optional help="Active installations of the chosen customer.">
                        <x-form.select>
                            <option value="">Not set</option>
                            <template x-for="i in installations.filter(i => String(i.client_id) === clientId)" :key="i.id">
                                <option :value="i.id" x-text="i.name" :selected="String(i.id) === @js($oldStr('installation_id', $access->installation_id))"></option>
                            </template>
                        </x-form.select>
                    </x-form.field>
                </x-form.section>

                <x-form.section title="Technician and time">
                    <x-form.field name="technician_user_id" label="Technician" help="Who will do the work.">
                        <x-form.select>
                            @foreach($technicians as $user)
                                <option value="{{ $user->id }}" @selected($oldStr('technician_user_id', $access->technician_user_id) === (string) $user->id)>{{ $user->name }}</option>
                            @endforeach
                        </x-form.select>
                    </x-form.field>

                    <x-form.field name="requested_minutes" label="Duration needed (minutes)" help="At least 15. The approver can approve less time, not more.">
                        <x-form.input type="number" min="15" step="15" :value="old('requested_minutes', $access->requested_minutes)" required />
                    </x-form.field>
                </x-form.section>

                <x-form.section title="The work" :description="$access->ticket_id ? 'The ticket is linked to this request.' : null">
                    <x-form.field name="reason" label="Reason" full>
                        <x-form.textarea rows="3" :value="old('reason')" required />
                    </x-form.field>

                    <x-form.field name="scope" label="Scope" full help="What will be accessed and changed.">
                        <x-form.textarea rows="3" :value="old('scope')" required />
                    </x-form.field>
                </x-form.section>

                <x-form.footer :cancel="route('access.index')" submit="Send for approval" note="The request is logged with your name." />
            </form>
        </div>
    </div>
</x-app-layout>
