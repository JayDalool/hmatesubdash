<x-page eyebrow="Support" title="Log a ticket" subtitle="For issues reported by phone or email. These tickets stay in HUB: replies are not sent to H-Mate.">
    <form method="POST" action="{{ route('tickets.store') }}" class="form-card grid grid-cols-1 md:grid-cols-12 gap-4"
          x-data="{ clientId: @js((string) old('client_id', $clientId)), branches: @js($branches) }">
        @csrf
        <div class="md:col-span-5">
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
                    <option :value="b.id" x-text="b.name"></option>
                </template>
            </select>
        </div>
        <div class="md:col-span-3">
            <label class="form-label" for="priority">Priority</label>
            <select id="priority" name="priority" class="input">
                @foreach(config('tickets.priorities') as $value => $p)
                    <option value="{{ $value }}" @selected(old('priority', 'medium') === $value)>{{ $p['label'] }}</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-8">
            <label class="form-label" for="subject">Subject</label>
            <input id="subject" type="text" name="subject" value="{{ old('subject') }}" class="input" maxlength="255" required>
        </div>
        <div class="md:col-span-4">
            <label class="form-label" for="category">Category</label>
            <input id="category" type="text" name="category" value="{{ old('category') }}" class="input" maxlength="100">
        </div>
        <div class="md:col-span-6">
            <label class="form-label" for="reporter_name">Reported by</label>
            <input id="reporter_name" type="text" name="reporter_name" value="{{ old('reporter_name') }}" class="input">
        </div>
        <div class="md:col-span-6">
            <label class="form-label" for="reporter_email">Their email</label>
            <input id="reporter_email" type="email" name="reporter_email" value="{{ old('reporter_email') }}" class="input">
        </div>
        <div class="md:col-span-12">
            <label class="form-label" for="body">What they reported</label>
            <textarea id="body" name="body" rows="6" class="textarea-modern" required>{{ old('body') }}</textarea>
        </div>
        <div class="md:col-span-12 flex justify-end gap-3">
            <a href="{{ route('tickets.index') }}" class="btn-secondary">Cancel</a>
            <button class="btn-primary">Create ticket</button>
        </div>
    </form>
</x-page>
