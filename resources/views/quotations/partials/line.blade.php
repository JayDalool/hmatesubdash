{{-- One quotation line, posted as items[$i][…]. Expects $i (the line's index, or __INDEX__ in the
     template for added lines), $line (its fields), $number (its place on the page, null in the
     template), $products and $currency. Ids are the error keys (items.0.unit_price), so the error
     summary links to the field; a line's fields read the form's client, plans and branches. --}}
@php
    $id = fn (string $field) => "items.{$i}.{$field}";
    $error = fn (string $field) => $errors->first("items.{$i}.{$field}");
    $control = fn (string $field) => $error($field)
        ? 'border-[#dc3c3d] ring-1 ring-[#dc3c3d] focus:border-[#dc3c3d] focus:ring-[#dc3c3d]'
        : 'border-black/[.14] focus:border-blue-600 focus:ring-blue-600';
    $label = 'mb-1.5 flex items-baseline gap-1.5 text-[13px] font-medium text-gray-900';
    $optional = '<span class="text-xs font-normal text-gray-500">optional</span>';
    $number ??= null;
    $num = fn ($v) => is_numeric($v) ? (float) $v : 0.0;
    // As QuotationItem::total(): price per term to the cent, then × terms.
    $lineTotal = round(round($num($line['unit_price']) * $num($line['quantity']) * (1 - $num($line['discount_percent']) / 100), 2) * $num($line['periods']), 2);
@endphp
<div role="group" aria-labelledby="items.{{ $i }}-title" data-line
     class="rounded-lg border border-black/[.08] bg-[#fbfbfc] p-3 sm:p-4"
     x-data="quotationLine(@js((string) $i), @js($line))" x-effect="totals[index] = total()">
    <div class="mb-3 flex items-center justify-between gap-3">
        <h3 id="items.{{ $i }}-title" class="text-[13px] font-semibold">Line <span x-text="number()">{{ $number }}</span></h3>
        <button type="button" class="text-[13px] font-medium text-[#a32222] hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 rounded"
                x-show="order.length > 1" x-cloak x-on:click="remove()">
            Remove<span class="sr-only"> line <span x-text="number()">{{ $number }}</span></span>
        </button>
    </div>

    <div class="grid grid-cols-2 gap-x-3 gap-y-3 sm:grid-cols-4">
        <div class="col-span-2 min-w-0">
            <label for="{{ $id('product_id') }}" class="{{ $label }}">Product</label>
            <select id="{{ $id('product_id') }}" name="items[{{ $i }}][product_id]" required
                    x-model="product_id" x-on:change="subscription_plan_id = ''"
                    @if($error('product_id')) aria-describedby="{{ $id('product_id') }}-error" aria-invalid="true" @endif
                    class="block h-9 w-full rounded-lg py-0 pl-2.5 pr-8 text-sm text-gray-900 {{ $control('product_id') }}">
                <option value="">Choose…</option>
                @foreach($products as $product)
                    <option value="{{ $product->id }}" @selected((string) $line['product_id'] === (string) $product->id)>{{ $product->name }}</option>
                @endforeach
            </select>
            @include('quotations.partials.line-error', ['field' => 'product_id'])
        </div>

        <div class="col-span-2 min-w-0">
            <label for="{{ $id('subscription_plan_id') }}" class="{{ $label }}">Plan{!! $optional !!}</label>
            {{-- The chosen product's plans; picking one (or changing the term) fills the price from it. --}}
            <select id="{{ $id('subscription_plan_id') }}" name="items[{{ $i }}][subscription_plan_id]"
                    x-model="subscription_plan_id" x-on:change="usePlanPrice()"
                    @if($error('subscription_plan_id')) aria-describedby="{{ $id('subscription_plan_id') }}-error" aria-invalid="true" @endif
                    class="block h-9 w-full rounded-lg py-0 pl-2.5 pr-8 text-sm text-gray-900 {{ $control('subscription_plan_id') }}">
                <option value="">No plan</option>
                <template x-for="plan in plansFor(product_id)" :key="plan.id">
                    <option :value="plan.id" x-text="plan.name" :selected="String(plan.id) === String(subscription_plan_id)"></option>
                </template>
            </select>
            @include('quotations.partials.line-error', ['field' => 'subscription_plan_id'])
        </div>

        <div class="col-span-2 min-w-0">
            <label for="{{ $id('branch_id') }}" class="{{ $label }}">Branch{!! $optional !!}</label>
            <select id="{{ $id('branch_id') }}" name="items[{{ $i }}][branch_id]" x-model="branch_id"
                    @if($error('branch_id')) aria-describedby="{{ $id('branch_id') }}-error" aria-invalid="true" @endif
                    class="block h-9 w-full rounded-lg py-0 pl-2.5 pr-8 text-sm text-gray-900 {{ $control('branch_id') }}">
                <option value="">Whole client</option>
                <template x-for="branch in branchesForClient()" :key="branch.id">
                    <option :value="branch.id" x-text="branch.name" :selected="String(branch.id) === String(branch_id)"></option>
                </template>
            </select>
            @include('quotations.partials.line-error', ['field' => 'branch_id'])
        </div>

        <div class="col-span-2 min-w-0">
            <label for="{{ $id('description') }}" class="{{ $label }}">Description{!! $optional !!}</label>
            <input type="text" id="{{ $id('description') }}" name="items[{{ $i }}][description]" value="{{ $line['description'] }}" maxlength="255"
                   x-model="description"
                   @if($error('description')) aria-describedby="{{ $id('description') }}-error" aria-invalid="true" @endif
                   class="block h-9 w-full rounded-lg px-2.5 py-0 text-sm text-gray-900 placeholder:text-gray-400 {{ $control('description') }}">
            @include('quotations.partials.line-error', ['field' => 'description'])
        </div>

        <div class="min-w-0">
            <label for="{{ $id('term') }}" class="{{ $label }}">Term</label>
            <select id="{{ $id('term') }}" name="items[{{ $i }}][term]" x-model="term" x-on:change="usePlanPrice()"
                    @if($error('term')) aria-describedby="{{ $id('term') }}-error" aria-invalid="true" @endif
                    class="block h-9 w-full rounded-lg py-0 pl-2.5 pr-8 text-sm text-gray-900 {{ $control('term') }}">
                @foreach(['monthly' => 'Monthly', 'annual' => 'Annual'] as $value => $text)
                    <option value="{{ $value }}" @selected($line['term'] === $value)>{{ $text }}</option>
                @endforeach
            </select>
            @include('quotations.partials.line-error', ['field' => 'term'])
        </div>

        <div class="min-w-0">
            <label for="{{ $id('periods') }}" class="{{ $label }}" x-text="term === 'annual' ? 'Years' : 'Months'">{{ $line['term'] === 'monthly' ? 'Months' : 'Years' }}</label>
            <input type="number" min="1" id="{{ $id('periods') }}" name="items[{{ $i }}][periods]" value="{{ $line['periods'] }}" required
                   x-model.number="periods"
                   @if($error('periods')) aria-describedby="{{ $id('periods') }}-error" aria-invalid="true" @endif
                   class="block h-9 w-full rounded-lg px-2.5 py-0 text-sm tabular-nums text-gray-900 {{ $control('periods') }}">
            @include('quotations.partials.line-error', ['field' => 'periods'])
        </div>

        <div class="col-span-2 min-w-0">
            <label for="{{ $id('unit_price') }}" class="{{ $label }}">Price per term</label>
            <div @class([
                'flex items-stretch overflow-hidden rounded-lg border bg-white',
                'border-[#dc3c3d] ring-1 ring-[#dc3c3d]' => $error('unit_price'),
                'border-black/[.14] focus-within:border-blue-600 focus-within:ring-1 focus-within:ring-blue-600' => ! $error('unit_price'),
            ])>
                <span id="{{ $id('unit_price') }}-currency" class="grid place-items-center bg-gray-100 px-2.5 text-[13px] text-gray-600">{{ $currency }}</span>
                <input type="number" step="0.01" min="0" max="9999999999.99" id="{{ $id('unit_price') }}" name="items[{{ $i }}][unit_price]" value="{{ $line['unit_price'] }}" placeholder="0.00" required
                       x-model.number="unit_price"
                       aria-describedby="{{ $id('unit_price') }}-currency{{ $error('unit_price') ? ' ' . $id('unit_price') . '-error' : '' }}" @if($error('unit_price')) aria-invalid="true" @endif
                       class="h-[34px] min-w-0 flex-1 border-0 px-2.5 text-right text-sm tabular-nums text-gray-900 placeholder:text-gray-400 focus:ring-0">
            </div>
            @include('quotations.partials.line-error', ['field' => 'unit_price'])
        </div>

        <div class="min-w-0">
            <label for="{{ $id('quantity') }}" class="{{ $label }}">Quantity</label>
            <input type="number" min="1" id="{{ $id('quantity') }}" name="items[{{ $i }}][quantity]" value="{{ $line['quantity'] }}" required
                   x-model.number="quantity"
                   @if($error('quantity')) aria-describedby="{{ $id('quantity') }}-error" aria-invalid="true" @endif
                   class="block h-9 w-full rounded-lg px-2.5 py-0 text-sm tabular-nums text-gray-900 {{ $control('quantity') }}">
            @include('quotations.partials.line-error', ['field' => 'quantity'])
        </div>

        <div class="min-w-0">
            <label for="{{ $id('discount_percent') }}" class="{{ $label }}">Discount %{!! $optional !!}</label>
            <input type="number" step="0.01" min="0" max="100" id="{{ $id('discount_percent') }}" name="items[{{ $i }}][discount_percent]" value="{{ $line['discount_percent'] }}"
                   x-model.number="discount_percent"
                   @if($error('discount_percent')) aria-describedby="{{ $id('discount_percent') }}-error" aria-invalid="true" @endif
                   class="block h-9 w-full rounded-lg px-2.5 py-0 text-sm tabular-nums text-gray-900 {{ $control('discount_percent') }}">
            @include('quotations.partials.line-error', ['field' => 'discount_percent'])
        </div>

        <div class="col-span-2 flex min-w-0 flex-col items-end justify-end text-right">
            <span class="text-xs text-gray-600">Line total</span>
            <span class="h-9 text-[15px] font-semibold leading-9 tabular-nums"><span x-text="money(total())">{{ number_format($lineTotal, 2) }}</span> {{ $currency }}</span>
        </div>
    </div>
</div>
