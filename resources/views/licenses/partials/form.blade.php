{{-- The license form for Add license, Add license for a client and the license page. Expects $action, $products,
     $branches (with client loaded unless $client is set), $plans (with product loaded), $cancel and $submit;
     $clients unless $client (a fixed client); $license on the license page.

     Picking a plan (or changing the term) fills the price from the plan, as a change of plan does on the
     license page: the plan's monthly price, × 12 for annual. Only an empty price, or the one it filled in
     itself, is replaced; a typed price never is. The server rules are the same either way. --}}
@use('App\Models\ClientProductSubscription')
@use('App\Support\Money')
@php
    $license ??= null;
    $client ??= null;
    $editing = $license !== null;
    // A tampered request can post a list (term[]=x); old() gives it back, and it is no value.
    $oldStr = fn (string $key, $default = null) => is_scalar($v = old($key, $default)) ? (string) $v : '';
    $term = old('term', $license?->term);
    $term = is_array($term) ? null : $term;
    // A license added before the term was asked for may have none; it keeps none until one is chosen.
    $termRequired = ! $editing || $license->term !== null;
    $price = $oldStr('price', $license?->price);
    $currency = \App\Support\Settings::currency();
    $termHelp = 'Monthly licenses show as expiring in their last ' . ClientProductSubscription::EXPIRING_WITHIN_DAYS['monthly']
        . ' days; annual ones in their last ' . ClientProductSubscription::EXPIRING_WITHIN_DAYS_OTHERWISE . '.'
        . ($editing ? ' Changing the term does not convert the price: update it too.' : '');
    $termInvalid = $errors->has('term');
    $priceInvalid = $errors->has('price');
    $fields = [
        'client_id' => 'Client', 'branch_id' => 'Covers', 'product_id' => 'Product', 'subscription_plan_id' => 'Plan', 'term' => 'Term',
        'start_date' => 'Start date', 'end_date' => 'End date', 'price' => 'Price per term', 'status' => 'Status',
        'license_key' => 'License key', 'notes' => 'Notes',
    ];
@endphp
{{-- On the license page the change-subscription form below has its own summary. --}}
<x-form.errors subject="license" :fields="$fields" :keys="$editing ? array_keys($fields) : null" />

<form method="POST" action="{{ $action }}" class="rounded-[10px] border border-black/[.08] bg-white"
      x-data="licenseForm(@js(['term' => $term, 'price' => $price, 'detect' => ! $editing]))">
    @csrf
    @if($editing)
        @method('PUT')
    @endif
    @if($client)
        <input type="hidden" name="client_id" value="{{ $client->id }}">
    @endif

    <x-form.section title="Client" description="Who the license is for.">
        @if($client)
            {{-- The fixed client carries the id the error summary links to, and shows a client_id error
                 (the client deleted meanwhile) under it. --}}
            <x-form.field name="client_id" label="Client" group>
                <p id="client_id" tabindex="-1" @if($errors->has('client_id')) aria-describedby="client_id-error" @endif
                   @class([
                       'flex h-9 items-center rounded-lg bg-gray-100 px-2.5 text-gray-900 focus:outline-none focus:ring-2 focus:ring-blue-600',
                       'ring-1 ring-[#dc3c3d]' => $errors->has('client_id'),
                   ])>{{ $client->name }}</p>
            </x-form.field>
        @else
            <x-form.field name="client_id" label="Client">
                <x-form.select required>
                    @unless($editing)
                        <option value="">Select client</option>
                    @endunless
                    @foreach($clients as $option)
                        <option value="{{ $option->id }}" @selected($oldStr('client_id', $license?->client_id) === (string) $option->id)>{{ $option->name }}</option>
                    @endforeach
                </x-form.select>
            </x-form.field>
        @endif

        <x-form.field name="branch_id" label="Covers" optional help="Pick a branch only if the license is for that branch alone.">
            <x-form.select>
                <option value="">Whole client</option>
                @foreach($branches as $branch)
                    <option value="{{ $branch->id }}" @selected($oldStr('branch_id', $license?->branch_id) === (string) $branch->id)>{{ $client ? '' : $branch->client?->name . ' · ' }}{{ $branch->name }}</option>
                @endforeach
            </x-form.select>
        </x-form.field>
    </x-form.section>

    <x-form.section title="Product and term" description="The plan sets the list price; the term decides how long each renewal adds.">
        <x-form.field name="product_id" label="Product">
            <x-form.select required>
                @unless($editing)
                    <option value="">Select product</option>
                @endunless
                @foreach($products as $product)
                    <option value="{{ $product->id }}" @selected($oldStr('product_id', $license?->product_id) === (string) $product->id)>{{ $product->name }}</option>
                @endforeach
            </x-form.select>
        </x-form.field>

        <x-form.field name="subscription_plan_id" label="Plan" optional>
            <x-form.select x-ref="plan" x-on:change="suggest()">
                <option value="">No plan</option>
                @foreach($plans as $plan)
                    <option value="{{ $plan->id }}" @if($plan->price !== null) data-price="{{ number_format((float) $plan->price, 2, '.', '') }}" @endif
                            @selected($oldStr('subscription_plan_id', $license?->subscription_plan_id) === (string) $plan->id)>
                        {{ $plan->product ? $plan->product->name . ' · ' : '' }}{{ $plan->name }}{{ $plan->price !== null ? ' · ' . Money::price($plan->price) . ' a month' : '' }}
                    </option>
                @endforeach
            </x-form.select>
        </x-form.field>

        {{-- Monthly or annual: a renewal adds one term, and the expiring window depends on it. --}}
        <x-form.field name="term" label="Term" full group :help="$termHelp">
            <div role="radiogroup" aria-labelledby="term-label" aria-describedby="term-help{{ $termInvalid ? ' term-error' : '' }}" @if($termInvalid) aria-invalid="true" @endif
                 @class(['inline-flex gap-0.5 rounded-lg border bg-gray-100 p-0.5', 'border-[#dc3c3d] ring-1 ring-[#dc3c3d]' => $termInvalid, 'border-black/[.14]' => ! $termInvalid])>
                @foreach(['monthly' => 'Monthly', 'annual' => 'Annual'] as $value => $text)
                    <label class="cursor-pointer rounded-md px-3.5 py-1 text-[13px] font-medium text-gray-600 hover:text-gray-900 has-[:checked]:bg-white has-[:checked]:text-gray-900 has-[:checked]:shadow-sm has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-blue-600">
                        <input type="radio" name="term" value="{{ $value }}" id="{{ $loop->first ? 'term' : 'term-' . $value }}" class="sr-only"
                               x-model="term" @checked($term === $value) @required($termRequired)>{{ $text }}
                    </label>
                @endforeach
            </div>
        </x-form.field>
    </x-form.section>

    <x-form.section title="Dates and price">
        <x-form.field name="start_date" label="Start date">
            <x-form.input type="date" :value="old('start_date', $license?->start_date?->format('Y-m-d'))" />
        </x-form.field>

        <x-form.field name="end_date" label="End date" help="A renewal adds one term to this date.">
            <x-form.input type="date" :value="old('end_date', $license?->end_date?->format('Y-m-d'))" />
        </x-form.field>

        <x-form.field name="price" label="Price per term">
            <div @class([
                'flex items-stretch overflow-hidden rounded-lg border bg-white',
                'border-[#dc3c3d] ring-1 ring-[#dc3c3d]' => $priceInvalid,
                'border-black/[.14] focus-within:border-blue-600 focus-within:ring-1 focus-within:ring-blue-600' => ! $priceInvalid,
            ])>
                <span id="price-currency" class="grid place-items-center bg-gray-100 px-2.5 text-[13px] text-gray-600">{{ $currency }}</span>
                <input type="number" step="0.01" min="0" max="99999999.99" id="price" name="price" value="{{ $price }}" x-model="price" placeholder="0.00"
                       aria-describedby="price-currency price-unit{{ $priceInvalid ? ' price-error' : '' }}"
                       :aria-describedby="'price-currency price-unit' + (suggesting() ? ' price-help' : '') + @js($priceInvalid ? ' price-error' : '')"
                       @if($priceInvalid) aria-invalid="true" @endif
                       class="h-[34px] min-w-0 flex-1 border-0 px-2.5 text-right text-sm tabular-nums text-gray-900 placeholder:text-gray-400 focus:ring-0">
                <span id="price-unit" class="grid place-items-center whitespace-nowrap bg-gray-100 px-2.5 text-[13px] text-gray-600" x-text="unit()">{{ ['monthly' => '/ month', 'annual' => '/ year'][$term] ?? '/ term' }}</span>
            </div>
            <p id="price-help" class="mt-1 text-xs text-gray-600" x-show="suggesting()" x-cloak aria-live="polite">
                Suggested from the plan: <span x-text="formula()"></span>. Change it for an agreed price.
            </p>
        </x-form.field>

        @if($editing)
            <x-form.field name="status" label="Status" help="Suspended, Cancelled and Terminated stay as set; otherwise the end date decides.">
                <x-form.select>
                    @foreach(['active' => 'Active', 'expiring' => 'Expiring', 'expired' => 'Expired', 'suspended' => 'Suspended', 'cancelled' => 'Cancelled', 'terminated' => 'Terminated'] as $value => $text)
                        <option value="{{ $value }}" @selected(old('status', $license->status) === $value)>{{ $text }}</option>
                    @endforeach
                </x-form.select>
            </x-form.field>
        @endif
    </x-form.section>

    <x-form.section title="Details" optional>
        <x-form.field name="license_key" label="License key">
            <x-form.input type="text" :value="old('license_key', $license?->license_key)" placeholder="e.g. HM-7Q2K-…" />
        </x-form.field>

        <x-form.field name="notes" label="Notes" full>
            <x-form.textarea rows="3" :value="old('notes', $license?->notes)" placeholder="Anything agreed with the client" />
        </x-form.field>
    </x-form.section>

    <x-form.footer :cancel="$cancel" :submit="$submit" note="The license is logged with your name." />
</form>

<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('licenseForm', ({ term, price, detect }) => ({
            term: term ?? '',
            price,
            plan: null,      // the chosen plan's monthly price
            suggested: null, // the price this form last filled in
            init() {
                this.plan = this.planPrice();
                // After a refused save on an Add form the price may still be the plan's: keep it a suggestion.
                if (detect && this.price !== '' && this.price === this.suggestion()) this.suggested = this.price;
                this.$watch('term', () => this.suggest());
            },
            planPrice() {
                const price = this.$refs.plan.selectedOptions[0]?.dataset.price;
                return price === undefined ? null : Number(price);
            },
            // The same rule as a change of plan on the license page: monthly price, × 12 for annual.
            suggestion() {
                if (this.plan === null || ! this.term) return null;
                return (Math.round(this.plan * (this.term === 'annual' ? 12 : 1) * 100) / 100).toFixed(2);
            },
            suggest() {
                this.plan = this.planPrice();
                const value = this.suggestion();
                if (value !== null && (this.price === '' || this.price === this.suggested)) {
                    this.price = value;
                    this.suggested = value;
                }
            },
            suggesting() {
                return this.suggested !== null && this.price === this.suggested && this.suggestion() === this.suggested;
            },
            unit() {
                return { monthly: '/ month', annual: '/ year' }[this.term] ?? '/ term';
            },
            formula() {
                return this.plan === null ? '' : (this.term === 'annual' ? '12 × ' : '') + this.plan.toFixed(2);
            },
        }));
    });
</script>
