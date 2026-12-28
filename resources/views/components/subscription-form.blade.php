<form method="POST" action="{{ $action }}"
      class="space-y-6 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm w-full">
  @csrf
  @method('PUT')

  @php
      // Reads the subscription the client or branch screen shows (see primarySubscription()).
      $subscription = $subscription ?? $entity->primarySubscription();
      $statusKey = old('is_suspended') ? 'suspended' : \App\Models\ClientProductSubscription::statusOf($subscription);
      $status = \App\Models\ClientProductSubscription::statusLabel($statusKey);
      $badge = \App\Models\ClientProductSubscription::statusBadge($statusKey);
      $planId = old('subscription_plan_id', $subscription?->subscription_plan_id);
  @endphp

  <div class="flex items-center justify-between mb-4">
    <h2 class="text-xl font-semibold">Current Status</h2>
    <span class="px-3 py-1 rounded-full text-sm font-medium {{ $badge }}">{{ $status }}</span>
  </div>

  <div x-data="subscriptionForm()"
       x-init="start(@js((int) $planId), @js((float) ($plans->find($planId)?->price ?? 0)), @js(old('subscription_start_date', $subscription?->start_date?->format('Y-m-d') ?? now()->toDateString())), @js((float) old('discount_percent', $subscription?->discount_percent ?? 0)), @js(old('term', $subscription?->term ?? 'monthly')), @js((bool) old('is_suspended', $subscription?->status === 'suspended')))"
       class="space-y-4">

    {{-- Plan Selection --}}
    <div>
      <label class="block text-sm font-medium text-gray-700">Subscription Plan</label>
      <select x-model="selectedPlan" @change="onPlanChange" class="w-full input">
        <template x-for="plan in plans" :key="plan.id">
          <option :value="plan.id" x-text="plan.label"></option>
        </template>
      </select>
    </div>

    {{-- Price Display --}}
    <div class="text-gray-700">
      <span class="font-medium">Price:</span>
      <span class="text-lg font-semibold">
        <span x-text="formattedPrice"></span> {{ \App\Support\Settings::currency() }}
        <span x-show="term==='annual'">/yr</span>
        <span x-show="term==='monthly'">/mo</span>
      </span>
    </div>

    {{-- Discount --}}
    <div class="flex items-center space-x-2">
      <label class="text-sm font-medium text-gray-700">Discount (%)</label>
      <input type="number" x-model.number="discountPercent" class="input w-24">
    </div>

    {{-- Dates + Term --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <div>
        <label class="block text-sm font-medium text-gray-700">Start Date</label>
        <input type="date" x-model="startDate" class="input w-full">
      </div>
      <div>
        <label class="block text-sm font-medium text-gray-700">Term</label>
        <select x-model="term" class="input w-full">
          <option value="monthly">Monthly</option>
          <option value="annual">Annual</option>
        </select>
      </div>
    </div>

    {{-- Dates Output --}}
    <div class="text-gray-700">
      <p><strong>Renewal Date:</strong> <span x-text="renewalDate"></span></p>
      <p><strong>End Date:</strong> <span x-text="endDate"></span></p>
    </div>

    {{-- Suspension Checkbox --}}
    <div>
      <label class="flex items-center space-x-2">
        <input type="checkbox" x-model="isSuspended" class="rounded">
        <span class="text-gray-700">Mark Subscription as Suspended</span>
      </label>
    </div>

    {{-- Hidden Inputs --}}
    <input type="hidden" name="subscription_plan_id" :value="selectedPlan">
    <input type="hidden" name="discount_percent" :value="discountPercent">
    <input type="hidden" name="subscription_start_date" :value="startDate">
    <input type="hidden" name="term" :value="term">
    <input type="hidden" name="is_suspended" :value="isSuspended ? 1 : 0">

    {{-- Submit --}}
    <div class="flex justify-end">
      <button type="submit" class="btn-primary">💾 Save Subscription</button>
    </div>
  </div>
</form>

<script>
function subscriptionForm() {
  return {
    plans: @json($plans->map(fn($p) => [
      'id' => $p->id,
      'label' => ($p->product ? $p->product->name . ' · ' : '') . $p->name . ' - ' . \App\Support\Money::price($p->price) . '/mo',
      'price' => $p->price
    ])),
    selectedPlan: null,
    basePrice: 0,
    formattedPrice: '0.00',
    discountPercent: 0,
    startDate: '',
    term: 'monthly',
    isSuspended: false,
    renewalDate: '',
    endDate: '',

    // Not named init(): Alpine calls a component's init() by itself, before x-init passes the values.
    start(planId, price, start, discount, term, suspended) {
      this.selectedPlan = planId;
      this.basePrice = price;
      this.startDate = start;
      this.discountPercent = discount;
      this.term = term;
      this.isSuspended = suspended;
      this.updatePrice();
      this.calculateDates();

      this.$watch('discountPercent', () => this.updatePrice());
      this.$watch('term', () => this.calculateDates());
      this.$watch('startDate', () => this.calculateDates());
    },

    onPlanChange() {
      const plan = this.plans.find(p => p.id == this.selectedPlan);
      this.basePrice = plan?.price ?? 0;
      this.updatePrice();
    },

    updatePrice() {
      const total = this.term === 'annual' ? this.basePrice * 12 : this.basePrice;
      const discount = total * (this.discountPercent / 100);
      this.formattedPrice = (total - discount).toFixed(2);
    },

    calculateDates() {
      const start = new Date(this.startDate);
      const end = new Date(start);
      const renewal = new Date(start);

      if (this.term === 'annual') {
        end.setFullYear(end.getFullYear() + 1);
        renewal.setFullYear(renewal.getFullYear() + 1);
      } else {
        end.setMonth(end.getMonth() + 1);
        renewal.setMonth(renewal.getMonth() + 1);
      }

      this.renewalDate = renewal.toISOString().split('T')[0];
      this.endDate = end.toISOString().split('T')[0];
    }
  }
}
</script>
