{{-- Optional branch and plan for a subscription. Expects $branches (with client loaded unless
     $hideClientName) and $plans (with product loaded). --}}
<div class="xl:col-span-4">
    <label class="form-label">Branch</label>
    <select name="branch_id" class="input">
        <option value="">Whole client</option>
        @foreach($branches as $branch)
            <option value="{{ $branch->id }}" {{ (string) old('branch_id', $selectedBranch ?? '') === (string) $branch->id ? 'selected' : '' }}>
                {{ empty($hideClientName) ? $branch->client?->name . ' · ' : '' }}{{ $branch->name }}
            </option>
        @endforeach
    </select>
    @error('branch_id') <p class="mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
</div>

<div class="xl:col-span-4">
    <label class="form-label">Plan</label>
    <select name="subscription_plan_id" class="input">
        <option value="">No plan</option>
        @foreach($plans as $plan)
            <option value="{{ $plan->id }}" {{ (string) old('subscription_plan_id', $selectedPlan ?? '') === (string) $plan->id ? 'selected' : '' }}>
                {{ $plan->product ? $plan->product->name . ' · ' : '' }}{{ $plan->name }}
            </option>
        @endforeach
    </select>
    @error('subscription_plan_id') <p class="mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
</div>
