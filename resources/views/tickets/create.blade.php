{{-- Log a ticket taken by phone or email. The branch list follows the chosen client (Alpine). --}}
<x-app-layout>
    @php
        $fields = [
            'client_id' => 'Client', 'branch_id' => 'Branch', 'subject' => 'Subject', 'priority' => 'Priority', 'category' => 'Category',
            'body' => 'What they reported', 'reporter_name' => "Reporter's name", 'reporter_email' => "Reporter's email",
        ];
        $clientId = old('client_id', $clientId);
        $branchId = old('branch_id');
        // A tampered request can post a list (branch_id[]=1); old() gives it back, and it is no id.
        $clientId = is_array($clientId) ? '' : (string) $clientId;
        $branchId = is_array($branchId) ? '' : (string) $branchId;
    @endphp
    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        <x-flash :with-errors="false" />

        <div>
            <nav aria-label="Breadcrumb" class="mb-1.5 text-[13px] text-gray-600">
                <a href="{{ route('tickets.index') }}" class="hover:underline">Tickets</a> / <span aria-current="page">Log a ticket</span>
            </nav>
            <h1 class="text-[22px] font-semibold tracking-tight">Log a ticket</h1>
            <p class="mt-0.5 text-[13px] text-gray-600">For issues reported by phone or email. These tickets stay in HUB: replies are not sent to H-Mate.</p>
        </div>

        <div class="max-w-[760px] space-y-4">
            <x-form.errors subject="ticket" :fields="$fields" />

            <form method="POST" action="{{ route('tickets.store') }}" class="rounded-[10px] border border-black/[.08] bg-white"
                  x-data="{ clientId: @js($clientId), branchId: @js($branchId), branches: @js($branches) }">
                @csrf

                <x-form.section title="Client" description="Who the issue is for.">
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
                                <option :value="b.id" x-text="b.name" :selected="String(b.id) === branchId"></option>
                            </template>
                        </x-form.select>
                    </x-form.field>
                </x-form.section>

                <x-form.section title="The issue">
                    <x-form.field name="subject" label="Subject" full>
                        <x-form.input type="text" :value="old('subject')" maxlength="255" required />
                    </x-form.field>

                    <x-form.field name="priority" label="Priority" help="Sets the first-response and resolution targets.">
                        <x-form.select>
                            @foreach(config('tickets.priorities') as $value => $p)
                                <option value="{{ $value }}" @selected(old('priority', 'medium') === $value)>{{ $p['label'] }}</option>
                            @endforeach
                        </x-form.select>
                    </x-form.field>

                    <x-form.field name="category" label="Category" optional>
                        <x-form.input type="text" :value="old('category')" maxlength="100" />
                    </x-form.field>

                    <x-form.field name="body" label="What they reported" full>
                        <x-form.textarea rows="6" :value="old('body')" required />
                    </x-form.field>
                </x-form.section>

                <x-form.section title="Reported by" optional description="Who called or emailed.">
                    <x-form.field name="reporter_name" label="Name">
                        <x-form.input type="text" :value="old('reporter_name')" />
                    </x-form.field>

                    <x-form.field name="reporter_email" label="Email">
                        <x-form.input type="email" :value="old('reporter_email')" />
                    </x-form.field>
                </x-form.section>

                <x-form.footer :cancel="route('tickets.index')" submit="Create ticket" note="The ticket is logged with your name." />
            </form>
        </div>
    </div>
</x-app-layout>
