@php
    // Reads the subscription the client or branch screen shows (see primarySubscription()).
    $subscription = $subscription ?? $entity->primarySubscription();
    // The form only starts subscriptions, so it offers plans of products this client or branch
    // has no subscription for yet (SubscriptionController::update refuses the others).
    $taken = ($entity instanceof \App\Models\Branch ? $entity->subscriptions : $entity->clientSubscriptions)->pluck('product_id');
    $plans = $plans->whereNotIn('product_id', $taken)->values();
@endphp

@if($subscription)
  {{-- An existing subscription is changed on its license page only, where plan changes,
       suspensions and endings are recorded with a reason. This form used to rewrite its dates,
       price and status on every save. --}}
  @php
      $statusKey = \App\Models\ClientProductSubscription::statusOf($subscription);
      $per = $subscription->term === 'annual' ? 'year' : 'month';
  @endphp
  <div class="space-y-4 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm w-full">
    <div class="flex items-center justify-between">
      <h2 class="text-xl font-semibold">Current Status</h2>
      <span class="px-3 py-1 rounded-full text-sm font-medium {{ \App\Models\ClientProductSubscription::statusBadge($statusKey) }}">{{ \App\Models\ClientProductSubscription::statusLabel($statusKey) }}</span>
    </div>
    <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-2 text-sm">
      <div><dt class="text-slate-500">Product</dt><dd class="font-medium text-slate-900">{{ $subscription->product?->name ?? '—' }}</dd></div>
      <div><dt class="text-slate-500">Plan</dt><dd class="font-medium text-slate-900">{{ $subscription->plan?->name ?? 'No plan' }}</dd></div>
      <div><dt class="text-slate-500">Price</dt><dd class="font-medium text-slate-900">{{ \App\Support\Money::price($subscription->price) }} per {{ $per }}</dd></div>
      <div><dt class="text-slate-500">Runs</dt><dd class="font-medium text-slate-900">{{ $subscription->start_date?->format('Y-m-d') ?? '—' }} to {{ $subscription->end_date?->format('Y-m-d') ?? '—' }}</dd></div>
    </dl>
    <p class="text-sm text-slate-600">Change the plan, price, dates or status on the license page. Changes there are kept in its history.</p>
    <div class="flex justify-end">
      <a href="{{ route('licenses.edit', $subscription) }}" class="btn-primary">Open license</a>
    </div>
  </div>
@endif

@if(! $subscription || $plans->isNotEmpty())
<form method="POST" action="{{ $action }}"
      class="space-y-6 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm w-full">
  @csrf
  @method('PUT')

  @php
      $statusKey = old('is_suspended') ? 'suspended' : \App\Models\ClientProductSubscription::statusOf(null);
      $status = \App\Models\ClientProductSubscription::statusLabel($statusKey);
      $badge = \App\Models\ClientProductSubscription::statusBadge($statusKey);
      // Start on the first plan the select shows: with no change event (one plan left, picked
      // again) Alpine would otherwise send 0, which is refused.
      $planId = old('subscription_plan_id', $plans->first()?->id);
      // A tampered request can post a list (subscription_plan_id[]=1); it is no plan, so start on the first.
      $planId = is_array($planId) ? $plans->first()?->id : $planId;
  @endphp

  <div class="flex items-center justify-between mb-4">
    <h2 class="text-xl font-semibold">{{ $subscription ? 'Start a subscription for another product' : 'Start a subscription' }}</h2>
    @unless($subscription)
      <span class="px-3 py-1 rounded-full text-sm font-medium {{ $badge }}">{{ $status }}</span>
    @endunless
  </div>

  <div x-data="subscriptionForm()"
       x-init="start(@js((int) $planId), @js((float) ($plans->find($planId)?->price ?? 0)), @js(old('subscription_start_date', now()->toDateString())), @js((float) old('discount_percent', 0)), @js(old('term', 'monthly')), @js((bool) old('is_suspended', false)))"
       class="space-y-4">

    {{-- Plan Selection --}}
    <div>
      <label class="block text-sm font-medium text-gray-700">Subscription Plan</label>
      <select x-model="selectedPlan" @change="onPlanChange" class="w-full input">
        <template x-for="plan in plans" :key="plan.id">
          {{-- :selected as well as x-model: x-model sets the value before x-for adds the options,
               so after a refused save the select showed the first plan, not the one sent. --}}
          <option :value="plan.id" :selected="plan.id == selectedPlan" x-text="plan.label"></option>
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
      <button type="submit" class="btn-primary">Start subscription</button>
    </div>
  </div>
</form>
@endif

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
