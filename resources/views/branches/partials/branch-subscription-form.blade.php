<form method="POST" action="{{ route('branches.subscription.update', $branch) }}"
      class="space-y-6 bg-white p-6 rounded shadow">
  @csrf
  @method('PUT')

  <h2 class="text-xl font-semibold text-gray-700">Branch Subscription</h2>

  {{-- Plan Selection --}}
  <div>
    <label class="block text-sm font-medium text-gray-700">Plan</label>
        <select name="subscription_plan_id" required>
          <option value="">Select a Plan</option>
          @foreach ($plans as $plan)
            <option value="{{ $plan->id }}"
              {{ old('subscription_plan_id', $client->subscription_plan_id) == $plan->id ? 'selected' : '' }}>
              {{ $plan->name }} — {{ \App\Support\Money::price($plan->price) }}
            </option>
          @endforeach
        </select>

  </div>

  {{-- Price per Month --}}
  <div>
    <label class="block text-sm font-medium text-gray-700">Custom Monthly Price</label>
    <input type="number" name="price_per_month" class="input" step="0.01"
           value="{{ old('price_per_month', $branch->price_per_month) }}" placeholder="Leave blank for plan default">
  </div>

  {{-- Discount --}}
  <div>
    <label class="block text-sm font-medium text-gray-700">Discount (%)</label>
    <input type="number" name="discount_percent" class="input"
           value="{{ old('discount_percent', $branch->discount_percent) }}" step="1" max="100">
  </div>

  {{-- Subscription Start Date --}}
  <div>
    <label class="block text-sm font-medium text-gray-700">Start Date</label>
    <input type="date" name="subscription_start_date" class="input"
           value="{{ old('subscription_start_date', optional($branch->subscription_start_date)->format('Y-m-d')) }}">
  </div>

  {{-- Subscription End Date --}}
  <div>
    <label class="block text-sm font-medium text-gray-700">End Date</label>
    <input type="date" name="subscription_end_date" class="input"
           value="{{ old('subscription_end_date', optional($branch->subscription_end_date)->format('Y-m-d')) }}">
  </div>

  {{-- Term --}}
  <div>
    <label class="block text-sm font-medium text-gray-700">Term</label>
    <select name="term" class="input">
      <option value="monthly" {{ $branch->term === 'monthly' ? 'selected' : '' }}>Monthly</option>
      <option value="annual" {{ $branch->term === 'annual' ? 'selected' : '' }}>Annual</option>
    </select>
  </div>

  {{-- Suspension --}}
  <div>
    <label class="inline-flex items-center">
      <input type="checkbox" name="is_suspended" value="1" {{ $branch->is_suspended ? 'checked' : '' }}>
      <span class="ml-2 text-sm text-gray-700">Suspended</span>
    </label>
  </div>

  <div class="text-right">
    <button type="submit" class="btn-primary">💾 Save Subscription</button>
  </div>
</form>
