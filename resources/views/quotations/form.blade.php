@php
    $editing = $quotation->exists;
    $lines = old('items', $editing
        ? $quotation->items->map(fn ($i) => $i->only(['product_id', 'subscription_plan_id', 'branch_id', 'description', 'term', 'periods', 'quantity', 'unit_price', 'discount_percent']))->all()
        : [['product_id' => '', 'subscription_plan_id' => '', 'branch_id' => '', 'description' => '', 'term' => 'annual', 'periods' => 1, 'quantity' => 1, 'unit_price' => '', 'discount_percent' => 0]]);

    // Coming from a converted lead: start the first line with the lead's product, plan and
    // branch count (a lead can have a branch count without a product).
    if (! $editing && ! old('items')) {
        if (request('product_id')) {
            $leadPlan = $plans->firstWhere('id', (int) request('subscription_plan_id'));
            $lines[0]['product_id'] = (string) request('product_id');
            if ($leadPlan && (int) $leadPlan->product_id === (int) request('product_id')) {
                $lines[0]['subscription_plan_id'] = (string) $leadPlan->id;
                $lines[0]['unit_price'] = round((float) $leadPlan->price * 12, 2);
            }
        }
        if (request()->integer('quantity') > 0) {
            $lines[0]['quantity'] = request()->integer('quantity');
        }
    }
@endphp

<x-page eyebrow="Commercial" :title="$editing ? 'Edit quotation ' . $quotation->number : 'New quotation'" subtitle="Price per term is before discount. Line total = price × quantity × terms, less discount.">
    <form method="POST" action="{{ $editing ? route('quotations.update', $quotation) : route('quotations.store') }}"
          class="space-y-6"
          x-data="quotationForm(@js(array_values($lines)), @js($plans), @js($branches), @js(old('client_id', $quotation->client_id)), @js((float) old('tax_percent', $quotation->tax_percent ?? 0)))">
        @csrf
        @if($editing) @method('PUT') @endif

        @if(($lead ?? null)?->expected_value !== null)
            <p class="rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600">
                Expected value on the lead: {{ \App\Support\Money::format($lead->expected_value, $lead->currency) }}{{ $lead->branches_count ? " for {$lead->branches_count} " . \Illuminate\Support\Str::plural('branch', $lead->branches_count) : '' }}. For reference only; the prices below are the plan prices.
            </p>
        @endif

        <section class="form-card grid grid-cols-1 md:grid-cols-12 gap-4">
            <div class="md:col-span-4">
                <label class="form-label" for="client_id">Client</label>
                <select id="client_id" name="client_id" class="input" x-model="clientId" required>
                    <option value="">Choose…</option>
                    @foreach($clients as $client)
                        <option value="{{ $client->id }}">{{ $client->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="form-label" for="issue_date">Issue date</label>
                <input id="issue_date" type="date" name="issue_date" value="{{ old('issue_date', $quotation->issue_date?->format('Y-m-d')) }}" class="input" required>
            </div>
            <div class="md:col-span-2">
                <label class="form-label" for="valid_until">Valid until</label>
                <input id="valid_until" type="date" name="valid_until" value="{{ old('valid_until', $quotation->valid_until?->format('Y-m-d')) }}" class="input">
            </div>
            <div class="md:col-span-2">
                <label class="form-label" for="currency">Currency</label>
                <input id="currency" type="text" value="{{ $quotation->currency }}" class="input bg-slate-50 text-slate-500" readonly>
            </div>
            <div class="md:col-span-2">
                <label class="form-label" for="tax_percent">Tax / fees %</label>
                <input id="tax_percent" type="number" step="0.01" min="0" max="100" name="tax_percent" x-model.number="tax" class="input">
            </div>
        </section>

        <section class="form-card space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-lg font-semibold text-slate-900">Lines</h2>
                <button type="button" class="btn-secondary" x-on:click="add()">+ Add line</button>
            </div>

            <template x-for="(line, i) in lines" :key="line.key">
                <div class="grid grid-cols-1 md:grid-cols-12 gap-3 border border-slate-200 rounded-2xl p-4 bg-slate-50">
                    <div class="md:col-span-3">
                        <label class="form-label">Product</label>
                        <select class="input" :name="`items[${i}][product_id]`" x-model="line.product_id" x-on:change="line.subscription_plan_id = ''" required>
                            <option value="">Choose…</option>
                            @foreach($products as $product)
                                <option value="{{ $product->id }}">{{ $product->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="md:col-span-3">
                        <label class="form-label">Plan</label>
                        <select class="input" :name="`items[${i}][subscription_plan_id]`" x-model="line.subscription_plan_id" x-on:change="usePlanPrice(line)">
                            <option value="">No plan</option>
                            <template x-for="plan in plansFor(line.product_id)" :key="plan.id">
                                <option :value="plan.id" x-text="plan.name" :selected="String(plan.id) === String(line.subscription_plan_id)"></option>
                            </template>
                        </select>
                    </div>
                    <div class="md:col-span-3">
                        <label class="form-label">Branch</label>
                        <select class="input" :name="`items[${i}][branch_id]`" x-model="line.branch_id">
                            <option value="">Whole client</option>
                            <template x-for="branch in branchesForClient()" :key="branch.id">
                                <option :value="branch.id" x-text="branch.name" :selected="String(branch.id) === String(line.branch_id)"></option>
                            </template>
                        </select>
                    </div>
                    <div class="md:col-span-3">
                        <label class="form-label">Description</label>
                        <input type="text" class="input" :name="`items[${i}][description]`" x-model="line.description" maxlength="255">
                    </div>
                    <div class="md:col-span-2">
                        <label class="form-label">Term</label>
                        <select class="input" :name="`items[${i}][term]`" x-model="line.term" x-on:change="usePlanPrice(line)">
                            <option value="monthly">Monthly</option>
                            <option value="annual">Annual</option>
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label class="form-label" x-text="line.term === 'annual' ? 'Years' : 'Months'"></label>
                        <input type="number" min="1" class="input" :name="`items[${i}][periods]`" x-model.number="line.periods" required>
                    </div>
                    <div class="md:col-span-2">
                        <label class="form-label">Quantity</label>
                        <input type="number" min="1" class="input" :name="`items[${i}][quantity]`" x-model.number="line.quantity" required>
                    </div>
                    <div class="md:col-span-2">
                        <label class="form-label">Price per term</label>
                        <input type="number" step="0.01" min="0" class="input" :name="`items[${i}][unit_price]`" x-model.number="line.unit_price" required>
                    </div>
                    <div class="md:col-span-2">
                        <label class="form-label">Discount %</label>
                        <input type="number" step="0.01" min="0" max="100" class="input" :name="`items[${i}][discount_percent]`" x-model.number="line.discount_percent">
                    </div>
                    <div class="md:col-span-2 flex items-end justify-between gap-2">
                        <div>
                            <p class="text-xs text-slate-500">Line total</p>
                            <p class="font-semibold text-slate-900" x-text="money(lineTotal(line))"></p>
                        </div>
                        <button type="button" class="text-sm text-rose-600 hover:underline" x-show="lines.length > 1" x-on:click="lines.splice(i, 1)">Remove</button>
                    </div>
                </div>
            </template>

            <div class="flex justify-end">
                <dl class="text-sm w-full sm:w-72 space-y-1">
                    <div class="flex justify-between"><dt class="text-slate-500">Subtotal</dt><dd x-text="money(subtotal())"></dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Tax / fees</dt><dd x-text="money(subtotal() * (tax || 0) / 100)"></dd></div>
                    <div class="flex justify-between font-semibold text-slate-900 border-t border-slate-200 pt-1"><dt>Total</dt><dd x-text="money(subtotal() * (1 + (tax || 0) / 100))"></dd></div>
                </dl>
            </div>
        </section>

        <section class="form-card">
            <label class="form-label" for="notes">Notes / terms shown on the quotation</label>
            <textarea id="notes" name="notes" rows="4" class="textarea-modern">{{ old('notes', $quotation->notes) }}</textarea>
        </section>

        <div class="flex justify-end gap-3">
            <a href="{{ $editing ? route('quotations.show', $quotation) : route('quotations.index') }}" class="btn-secondary">Cancel</a>
            <button type="submit" class="btn-primary">{{ $editing ? 'Save quotation' : 'Create quotation' }}</button>
        </div>
    </form>

    <script>
        function quotationForm(lines, plans, branches, clientId, tax) {
            let next = 0;
            const blank = () => ({ key: next++, product_id: '', subscription_plan_id: '', branch_id: '', description: '', term: 'annual', periods: 1, quantity: 1, unit_price: '', discount_percent: 0 });
            return {
                lines: lines.map(l => ({ ...blank(), ...l, key: next++ })),
                clientId: clientId ? String(clientId) : '',
                tax,
                add() { this.lines.push(blank()); },
                plansFor(productId) { return plans.filter(p => String(p.product_id) === String(productId)); },
                branchesForClient() { return branches.filter(b => String(b.client_id) === this.clientId); },
                usePlanPrice(line) {
                    const plan = plans.find(p => String(p.id) === String(line.subscription_plan_id));
                    if (plan) line.unit_price = Math.round(plan.price * (line.term === 'annual' ? 12 : 1) * 100) / 100;
                },
                // Same rounding as QuotationItem::total(): price per term to the cent, then × terms.
                lineTotal(l) {
                    const perTerm = Math.round((Number(l.unit_price) || 0) * (Number(l.quantity) || 0) * (1 - (Number(l.discount_percent) || 0) / 100) * 100) / 100;
                    return Math.round(perTerm * (Number(l.periods) || 0) * 100) / 100;
                },
                subtotal() { return this.lines.reduce((sum, l) => sum + this.lineTotal(l), 0); },
                money(v) { return v.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
            };
        }
    </script>
</x-page>
