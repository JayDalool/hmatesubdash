<x-page eyebrow="Live access" title="Request access" subtitle="A senior administrator approves the request. Access is only for this customer, this task and the approved time.">
    <form method="POST" action="{{ route('access.store') }}" class="form-card grid grid-cols-1 md:grid-cols-12 gap-4"
          x-data="{ clientId: @js((string) old('client_id', $access->client_id)), branches: @js($branches), installations: @js($installations) }">
        @csrf
        @if($access->ticket_id)<input type="hidden" name="ticket_id" value="{{ $access->ticket_id }}">@endif
        <div class="md:col-span-4">
            <label class="form-label" for="client_id">Customer</label>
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
                <option value="">—</option>
                <template x-for="b in branches.filter(b => String(b.client_id) === clientId)" :key="b.id">
                    <option :value="b.id" x-text="b.name" :selected="String(b.id) === @js((string) old('branch_id', $access->branch_id))"></option>
                </template>
            </select>
        </div>
        <div class="md:col-span-4">
            <label class="form-label" for="installation_id">Target installation</label>
            <select id="installation_id" name="installation_id" class="input">
                <option value="">—</option>
                <template x-for="i in installations.filter(i => String(i.client_id) === clientId)" :key="i.id">
                    <option :value="i.id" x-text="i.name" :selected="String(i.id) === @js((string) old('installation_id', $access->installation_id))"></option>
                </template>
            </select>
        </div>
        <div class="md:col-span-4">
            <label class="form-label" for="environment">Environment</label>
            <select id="environment" name="environment" class="input">
                @foreach(['production' => 'Production', 'test' => 'Test', 'training' => 'Training'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('environment', 'production') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-4">
            <label class="form-label" for="technician_user_id">Technician</label>
            <select id="technician_user_id" name="technician_user_id" class="input">
                @foreach($technicians as $user)
                    <option value="{{ $user->id }}" @selected((int) old('technician_user_id', $access->technician_user_id) === $user->id)>{{ $user->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-4">
            <label class="form-label" for="requested_minutes">Duration needed (minutes)</label>
            <input id="requested_minutes" type="number" min="15" step="15" name="requested_minutes" value="{{ old('requested_minutes', $access->requested_minutes) }}" class="input" required>
        </div>
        <div class="md:col-span-12">
            <label class="form-label" for="reason">Reason{{ $access->ticket_id ? ' (ticket linked)' : '' }}</label>
            <textarea id="reason" name="reason" rows="3" class="textarea-modern" required>{{ old('reason') }}</textarea>
        </div>
        <div class="md:col-span-12">
            <label class="form-label" for="scope">Scope: what will be accessed and changed</label>
            <textarea id="scope" name="scope" rows="3" class="textarea-modern" required>{{ old('scope') }}</textarea>
        </div>
        <div class="md:col-span-12 flex justify-end gap-3">
            <a href="{{ route('access.index') }}" class="btn-secondary">Cancel</a>
            <button class="btn-primary">Send for approval</button>
        </div>
    </form>
</x-page>
