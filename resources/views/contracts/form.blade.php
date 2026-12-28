@php $editing = $contract->exists; @endphp
<x-page eyebrow="Commercial" :title="$editing ? 'Edit contract ' . $contract->number : 'New contract'" :subtitle="$editing ? null : 'For a contract that did not come from a quotation. It starts with one instalment for the full value.'">
    <form method="POST" action="{{ $editing ? route('contracts.update', $contract) : route('contracts.store') }}" class="form-card space-y-6" x-data="{ status: @js(old('status', $contract->status)) }">
        @csrf
        @if($editing) @method('PUT') @endif

        <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
            <div class="md:col-span-5">
                <label class="form-label" for="client_id">Client</label>
                <select id="client_id" name="client_id" class="input" required>
                    <option value="">Choose…</option>
                    @foreach($clients as $client)
                        <option value="{{ $client->id }}" @selected(old('client_id', $contract->client_id) == $client->id)>{{ $client->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-3">
                <label class="form-label" for="status">Status</label>
                <select id="status" name="status" class="input" x-model="status">
                    @foreach(\App\Models\Contract::STATUSES as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="form-label" for="value">Value</label>
                <input id="value" type="number" step="0.01" min="0" name="value" value="{{ old('value', $contract->value) }}" class="input" required>
            </div>
            <div class="md:col-span-2">
                <label class="form-label" for="currency">Currency</label>
                <input id="currency" type="text" name="currency" maxlength="3" value="{{ old('currency', $contract->currency) }}" class="input uppercase" required>
            </div>
            <div class="md:col-span-4">
                <label class="form-label" for="issue_date">Issue date</label>
                <input id="issue_date" type="date" name="issue_date" value="{{ old('issue_date', $contract->issue_date?->format('Y-m-d')) }}" class="input" required>
            </div>
            <div class="md:col-span-4">
                <label class="form-label" for="start_date">Start date</label>
                <input id="start_date" type="date" name="start_date" value="{{ old('start_date', $contract->start_date?->format('Y-m-d')) }}" class="input" required>
            </div>
            <div class="md:col-span-4">
                <label class="form-label" for="end_date">End date</label>
                <input id="end_date" type="date" name="end_date" value="{{ old('end_date', $contract->end_date?->format('Y-m-d')) }}" class="input">
            </div>
            <div class="md:col-span-12" x-show="status === 'cancelled' || status === 'terminated'">
                <label class="form-label" for="status_reason">Reason for cancelling / terminating</label>
                <input id="status_reason" type="text" name="status_reason" value="{{ old('status_reason', $contract->status_reason) }}" class="input" maxlength="1000">
            </div>
            <div class="md:col-span-12">
                <label class="form-label" for="terms">Terms</label>
                <textarea id="terms" name="terms" rows="5" class="textarea-modern">{{ old('terms', $contract->terms) }}</textarea>
            </div>
            <div class="md:col-span-12">
                <label class="form-label" for="notes">Internal notes</label>
                <textarea id="notes" name="notes" rows="3" class="textarea-modern">{{ old('notes', $contract->notes) }}</textarea>
            </div>
        </div>

        <div class="flex justify-end gap-3">
            <a href="{{ $editing ? route('contracts.show', $contract) : route('contracts.index') }}" class="btn-secondary">Cancel</a>
            <button type="submit" class="btn-primary">{{ $editing ? 'Save contract' : 'Create contract' }}</button>
        </div>
    </form>
</x-page>
