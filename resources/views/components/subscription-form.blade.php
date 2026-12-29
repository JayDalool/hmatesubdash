@php
    // Reads the subscription the client or branch screen shows (see primarySubscription()).
    $subscription = $subscription ?? $entity->primarySubscription();
    // The form only starts subscriptions, so it offers plans of products this client or branch
    // has no subscription for yet (SubscriptionController::update refuses the others).
    $taken = ($entity instanceof \App\Models\Branch ? $entity->subscriptions : $entity->clientSubscriptions)->pluck('product_id');
    $plans = $plans->whereNotIn('product_id', $taken)->values();
    $subCard = 'min-w-0 rounded-[10px] border border-black/[.08] bg-white px-4 py-4 sm:px-[18px]';
    $subLabel = 'mb-1 block text-[13px] text-gray-600';
    $subInput = 'block w-full rounded-lg border-black/[.14] text-sm text-gray-900 focus:border-blue-600 focus:ring-blue-600';
@endphp

@if($subscription)
  {{-- An existing subscription is changed on its license page only, where plan changes,
       suspensions and endings are recorded with a reason. This form used to rewrite its dates,
       price and status on every save. --}}
  @php
      $statusKey = \App\Models\ClientProductSubscription::statusOf($subscription);
      $per = $subscription->term === 'annual' ? 'year' : 'month';
  @endphp
  <section class="{{ $subCard }}" aria-labelledby="subscription-current-heading">
    <div class="flex flex-wrap items-center gap-2.5">
      <h2 id="subscription-current-heading" class="text-sm font-semibold">Current status</h2>
      <x-list.badge :status="$statusKey" :text="\App\Models\ClientProductSubscription::statusLabel($statusKey)" />
    </div>
    <dl class="mt-2.5 grid grid-cols-[max-content_minmax(0,1fr)] gap-x-4 gap-y-1.5 text-[13px]">
      <dt class="text-gray-600">Product</dt><dd>{{ $subscription->product?->name ?? '—' }}</dd>
      <dt class="text-gray-600">Plan</dt><dd>{{ $subscription->plan?->name ?? 'No plan' }}</dd>
      <dt class="text-gray-600">Price</dt><dd class="tabular-nums">{{ \App\Support\Money::price($subscription->price) }} per {{ $per }}</dd>
      <dt class="text-gray-600">Runs</dt><dd class="tabular-nums">{{ $subscription->start_date?->format('Y-m-d') ?? '—' }} to {{ $subscription->end_date?->format('Y-m-d') ?? '—' }}</dd>
    </dl>
    <p class="mt-3 text-[13px] text-gray-600">Change the plan, price, dates or status on the license page. Changes there are kept in its history.</p>
    <div class="mt-3">
      <a href="{{ route('licenses.edit', $subscription) }}" class="btn-primary btn-sm">Open license</a>
    </div>
  </section>
@endif

@if(! $subscription || $plans->isNotEmpty())
<form method="POST" action="{{ $action }}" class="{{ $subCard }}" aria-labelledby="subscription-start-heading">
  @csrf
  @method('PUT')

  @php
      $statusKey = old('is_suspended') ? 'suspended' : \App\Models\ClientProductSubscription::statusOf(null);
      $status = \App\Models\ClientProductSubscription::statusLabel($statusKey);
      // Start on the first plan the select shows: with no change event (one plan left, picked
      // again) Alpine would otherwise send 0, which is refused.
      $planId = old('subscription_plan_id', $plans->first()?->id);
      // A tampered request can post a list (subscription_plan_id[]=1); it is no plan, so start on the first.
      $planId = is_array($planId) ? $plans->first()?->id : $planId;
  @endphp

  <div class="flex flex-wrap items-center gap-2.5">
    <h2 id="subscription-start-heading" class="text-sm font-semibold">{{ $subscription ? 'Start a subscription for another product' : 'Start a subscription' }}</h2>
    @unless($subscription)
      <x-list.badge :status="$statusKey" :text="$status" />
    @endunless
  </div>

  <div x-data="subscriptionForm()"
       x-init="start(@js((int) $planId), @js((float) ($plans->find($planId)?->price ?? 0)), @js(old('subscription_start_date', now()->toDateString())), @js((float) old('discount_percent', 0)), @js(old('term', 'monthly')), @js((bool) old('is_suspended', false)))"
       class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">

    {{-- Plan Selection --}}
    <div class="sm:col-span-2">
      <label for="subscription-plan" class="{{ $subLabel }}">Subscription plan</label>
      <select id="subscription-plan" x-model="selectedPlan" @change="onPlanChange" class="{{ $subInput }}">
        <template x-for="plan in plans" :key="plan.id">
          {{-- :selected as well as x-model: x-model sets the value before x-for adds the options,
               so after a refused save the select showed the first plan, not the one sent. --}}
          <option :value="plan.id" :selected="plan.id == selectedPlan" x-text="plan.label"></option>
        </template>
      </select>
    </div>

    {{-- Price Display --}}
    <p class="text-[13px] text-gray-600 sm:col-span-2">
      Price
      <span class="ml-1 text-base font-semibold tabular-nums text-gray-900">
        <span x-text="formattedPrice"></span> {{ \App\Support\Settings::currency() }}<span x-show="term==='annual'">/yr</span><span x-show="term==='monthly'">/mo</span>
      </span>
    </p>

    {{-- Discount --}}
    <div class="sm:col-span-2">
      <label for="subscription-discount" class="{{ $subLabel }}">Discount (%)</label>
      <input id="subscription-discount" type="number" x-model.number="discountPercent" class="{{ $subInput }} sm:w-32">
    </div>

    {{-- Dates + Term --}}
    <div>
      <label for="subscription-start" class="{{ $subLabel }}">Start date</label>
      <input id="subscription-start" type="date" x-model="startDate" class="{{ $subInput }}">
    </div>
    <div>
      <label for="subscription-term" class="{{ $subLabel }}">Term</label>
      <select id="subscription-term" x-model="term" class="{{ $subInput }}">
        <option value="monthly">Monthly</option>
        <option value="annual">Annual</option>
      </select>
    </div>

    {{-- Dates Output --}}
    <dl class="grid grid-cols-[max-content_minmax(0,1fr)] gap-x-4 gap-y-1.5 text-[13px] sm:col-span-2">
      <dt class="text-gray-600">Renewal date</dt><dd class="tabular-nums" x-text="renewalDate"></dd>
      <dt class="text-gray-600">End date</dt><dd class="tabular-nums" x-text="endDate"></dd>
    </dl>

    {{-- Suspension Checkbox --}}
    <label class="flex items-center gap-2 text-[13px] text-gray-900 sm:col-span-2">
      <input type="checkbox" x-model="isSuspended" class="rounded border-black/[.24] text-blue-600 focus:ring-blue-600">
      Mark subscription as suspended
    </label>

    {{-- Hidden Inputs --}}
    <input type="hidden" name="subscription_plan_id" :value="selectedPlan">
    <input type="hidden" name="discount_percent" :value="discountPercent">
    <input type="hidden" name="subscription_start_date" :value="startDate">
    <input type="hidden" name="term" :value="term">
    <input type="hidden" name="is_suspended" :value="isSuspended ? 1 : 0">

    {{-- Submit --}}
    <div class="sm:col-span-2">
      <button type="submit" class="btn-primary btn-sm">Start subscription</button>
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
