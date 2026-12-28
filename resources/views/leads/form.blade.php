@php $editing = $lead->exists; @endphp
<x-page eyebrow="Leads" :title="$editing ? 'Edit ' . $lead->company_name : 'Add lead'">
    <form method="POST" action="{{ $editing ? route('leads.update', $lead) : route('leads.store') }}" class="form-card grid grid-cols-1 md:grid-cols-12 gap-4"
          x-data="{ productId: @js((string) old('product_id', $lead->product_id)), plans: @js($plans) }">
        @csrf
        @if($editing) @method('PUT') @endif
        @foreach([
            'company_name' => ['Company / clinic', 6, 'text', true], 'contact_name' => ['Contact person', 6, 'text', false],
            'email' => ['Email', 4, 'email', false], 'phone' => ['Phone', 4, 'text', false], 'location' => ['Location', 4, 'text', false],
        ] as $field => [$label, $span, $type, $required])
            <div class="md:col-span-{{ $span }}">
                <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                <input id="{{ $field }}" type="{{ $type }}" name="{{ $field }}" value="{{ old($field, $lead->{$field}) }}" class="input" @required($required)>
            </div>
        @endforeach
        <div class="md:col-span-4">
            <label class="form-label" for="product_id">Interested in</label>
            <select id="product_id" name="product_id" class="input" x-model="productId">
                <option value="">—</option>
                @foreach($products as $product)
                    <option value="{{ $product->id }}">{{ $product->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-4">
            <label class="form-label" for="subscription_plan_id">Plan</label>
            <select id="subscription_plan_id" name="subscription_plan_id" class="input">
                <option value="">—</option>
                <template x-for="p in plans.filter(p => String(p.product_id) === productId)" :key="p.id">
                    <option :value="p.id" x-text="p.name" :selected="String(p.id) === @js((string) old('subscription_plan_id', $lead->subscription_plan_id))"></option>
                </template>
            </select>
        </div>
        <div class="md:col-span-2">
            <label class="form-label" for="branches_count">Branches</label>
            <input id="branches_count" type="number" min="0" name="branches_count" value="{{ old('branches_count', $lead->branches_count) }}" class="input">
        </div>
        <div class="md:col-span-2">
            <label class="form-label" for="expected_value">Expected value ({{ $lead->currency ?? \App\Support\Settings::currency() }})</label>
            <input id="expected_value" type="number" min="0" step="0.01" name="expected_value" value="{{ old('expected_value', $lead->expected_value) }}" class="input">
        </div>
        <div class="md:col-span-4">
            <label class="form-label" for="source">Source</label>
            <select id="source" name="source" class="input">
                <option value="">—</option>
                @foreach(config('leads.sources') as $source)
                    <option @selected(old('source', $lead->source) === $source)>{{ $source }}</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-4">
            <label class="form-label" for="owner_user_id">Owner</label>
            <select id="owner_user_id" name="owner_user_id" class="input">
                <option value="">—</option>
                @foreach($staff as $user)
                    <option value="{{ $user->id }}" @selected((int) old('owner_user_id', $lead->owner_user_id) === $user->id)>{{ $user->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-4">
            <label class="form-label" for="next_follow_up_on">Next follow-up</label>
            <input id="next_follow_up_on" type="date" name="next_follow_up_on" value="{{ old('next_follow_up_on', $lead->next_follow_up_on?->toDateString()) }}" class="input">
        </div>
        <div class="md:col-span-12">
            <label class="form-label" for="notes">Notes</label>
            <textarea id="notes" name="notes" rows="3" class="textarea-modern">{{ old('notes', $lead->notes) }}</textarea>
        </div>
        <div class="md:col-span-12 flex justify-end gap-3">
            <a href="{{ $editing ? route('leads.show', $lead) : route('leads.index') }}" class="btn-secondary">Cancel</a>
            <button class="btn-primary">Save</button>
        </div>
    </form>
</x-page>
