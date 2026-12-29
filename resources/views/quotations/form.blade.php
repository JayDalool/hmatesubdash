{{-- New quotation and Edit quotation. The lines are drawn here (partials/line), so a refused save
     shows every line as it was sent, with each line's errors beside its fields. Alpine adds and
     removes lines, fills a line's price from its plan and keeps the totals. --}}
@php
    // A tampered array value must not break the form; treat it as empty.
    $oldStr = fn (string $key, $default = null) => is_scalar($v = old($key, $default)) ? (string) $v : '';
    $editing = $quotation->exists;
    $currency = $quotation->currency;
    $blank = ['product_id' => '', 'subscription_plan_id' => '', 'branch_id' => '', 'description' => '', 'term' => 'annual', 'periods' => 1, 'quantity' => 1, 'unit_price' => '', 'discount_percent' => 0];
    $sent = old('items');
    $lines = is_array($sent) ? $sent : ($editing
        ? $quotation->items->map(fn ($i) => $i->only(array_keys($blank)))->all()
        : [$blank]);
    // Every line with every field, and only text or numbers in them.
    $lines = collect($lines)->filter(fn ($line) => is_array($line))
        ->map(fn ($line) => array_map(fn ($v) => is_scalar($v) ? $v : '', array_intersect_key($line, $blank) + $blank))
        ->all() ?: [$blank];

    // Coming from a converted lead: start the first line with the lead's product, plan and
    // branch count (a lead can have a branch count without a product).
    if (! $editing && ! old('items')) {
        // A tampered list (?product_id[]=x) is ignored.
        $leadProduct = is_scalar(request('product_id')) ? (string) request('product_id') : '';
        if ($leadProduct) {
            $leadPlan = $plans->firstWhere('id', (int) request('subscription_plan_id'));
            $lines[0]['product_id'] = $leadProduct;
            if ($leadPlan && (int) $leadPlan->product_id === (int) $leadProduct) {
                $lines[0]['subscription_plan_id'] = (string) $leadPlan->id;
                $lines[0]['unit_price'] = round((float) $leadPlan->price * 12, 2);
            }
        }
        if (request()->integer('quantity') > 0) {
            $lines[0]['quantity'] = request()->integer('quantity');
        }
    }

    $taxPercent = old('tax_percent', $quotation->tax_percent ?? 0);
    $taxPercent = is_scalar($taxPercent) ? $taxPercent : ($quotation->tax_percent ?? 0);
    $num = fn ($v) => is_numeric($v) ? (float) $v : 0.0;
    $subtotal = collect($lines)->sum(fn ($l) => round(round($num($l['unit_price']) * $num($l['quantity']) * (1 - $num($l['discount_percent']) / 100), 2) * $num($l['periods']), 2));

    $fields = ['client_id' => 'Client', 'issue_date' => 'Issue date', 'valid_until' => 'Valid until', 'items' => 'Lines'];
    foreach (array_keys($lines) as $n => $i) {
        $line = 'Line ' . ($n + 1);
        $fields += [
            "items.{$i}.product_id" => "{$line} product", "items.{$i}.subscription_plan_id" => "{$line} plan", "items.{$i}.branch_id" => "{$line} branch",
            "items.{$i}.description" => "{$line} description", "items.{$i}.term" => "{$line} term", "items.{$i}.periods" => "{$line} number of terms",
            "items.{$i}.unit_price" => "{$line} price per term", "items.{$i}.quantity" => "{$line} quantity", "items.{$i}.discount_percent" => "{$line} discount",
        ];
    }
    $fields += ['tax_percent' => 'Tax / fees %', 'notes' => 'Notes and terms'];
@endphp
<x-app-layout>
    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        <x-flash :with-errors="false" />

        <div>
            <nav aria-label="Breadcrumb" class="mb-1.5 text-[13px] text-gray-600">
                <a href="{{ route('quotations.index') }}" class="hover:underline">Quotations</a> /
                @if($editing)
                    <a href="{{ route('quotations.show', $quotation) }}" class="hover:underline">{{ $quotation->number }}</a> /
                    <span aria-current="page">Edit</span>
                @else
                    <span aria-current="page">New quotation</span>
                @endif
            </nav>
            <h1 class="text-[22px] font-semibold tracking-tight">{{ $editing ? 'Edit quotation ' . $quotation->number : 'New quotation' }}</h1>
            @unless($editing)
                <p class="mt-0.5 text-[13px] text-gray-600">It is saved as a draft. Mark it as sent and record the client's answer on the quotation page.</p>
            @endunless
        </div>

        <div class="max-w-[760px] space-y-4">
            @if(($lead ?? null)?->expected_value !== null)
                <p class="rounded-lg bg-gray-100 px-3 py-2.5 text-[13px] text-gray-700">
                    Expected value on the lead: {{ \App\Support\Money::format($lead->expected_value, $lead->currency) }}{{ $lead->branches_count ? " for {$lead->branches_count} " . \Illuminate\Support\Str::plural('branch', $lead->branches_count) : '' }}. For reference only; the prices below are the plan prices.
                </p>
            @endif

            <x-form.errors subject="quotation" :fields="$fields" />

            <form method="POST" action="{{ $editing ? route('quotations.update', $quotation) : route('quotations.store') }}"
                  class="rounded-[10px] border border-black/[.08] bg-white" x-on:submit="renumber()"
                  x-data="quotationForm(@js([
                      'plans' => $plans, 'branches' => $branches, 'clientId' => $oldStr('client_id', $quotation->client_id),
                      'tax' => (float) $taxPercent, 'next' => max(array_map('intval', array_keys($lines))) + 1,
                  ]))">
                @csrf
                @if($editing)
                    @method('PUT')
                @endif

                <x-form.section title="Client and dates">
                    <x-form.field name="client_id" label="Client" full>
                        <x-form.select x-model="clientId" required>
                            <option value="">Choose…</option>
                            @foreach($clients as $client)
                                <option value="{{ $client->id }}" @selected($oldStr('client_id', $quotation->client_id) === (string) $client->id)>{{ $client->name }}</option>
                            @endforeach
                        </x-form.select>
                    </x-form.field>

                    <x-form.field name="issue_date" label="Issue date">
                        <x-form.input type="date" :value="old('issue_date', $quotation->issue_date?->format('Y-m-d'))" required />
                    </x-form.field>

                    <x-form.field name="valid_until" label="Valid until" optional help="After this date it shows as Expired and cannot be accepted.">
                        <x-form.input type="date" :value="old('valid_until', $quotation->valid_until?->format('Y-m-d'))" />
                    </x-form.field>
                </x-form.section>

                <x-form.section title="Lines" description="Price per term is before discount. Line total = price × quantity × terms, less discount.">
                    <div class="space-y-3 sm:col-span-2" x-ref="lines">
                        @foreach($lines as $i => $line)
                            @include('quotations.partials.line', ['i' => $i, 'line' => $line, 'number' => $loop->iteration])
                        @endforeach
                    </div>

                    <template x-ref="newLine">
                        @include('quotations.partials.line', ['i' => '__INDEX__', 'line' => $blank, 'number' => null])
                    </template>

                    <div class="sm:col-span-2">
                        {{-- Also where the summary sends a "no lines" error. --}}
                        <button type="button" id="items" class="btn-secondary btn-sm" x-on:click="add()"
                                @error('items') aria-describedby="items-error" aria-invalid="true" @enderror>+ Add line</button>
                        @error('items')
                            <p id="items-error" class="mt-1 flex items-start gap-1 text-xs font-medium text-[#a32222]">
                                <x-heroicon-m-exclamation-circle class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true" />{{ $message }}
                            </p>
                        @enderror
                    </div>

                    <x-form.field name="tax_percent" label="Tax / fees %" optional>
                        <x-form.input type="number" step="0.01" min="0" max="100" :value="$taxPercent" x-model.number="tax" class="tabular-nums" />
                    </x-form.field>

                    <dl class="space-y-1 self-end text-[13px] tabular-nums">
                        <div class="flex justify-between gap-4"><dt class="text-gray-600">Subtotal</dt><dd x-text="money(subtotal())">{{ number_format($subtotal, 2) }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-gray-600">Tax / fees</dt><dd x-text="money(subtotal() * (tax || 0) / 100)">{{ number_format($subtotal * $num($taxPercent) / 100, 2) }}</dd></div>
                        <div class="flex justify-between gap-4 border-t border-black/[.08] pt-1 text-sm font-semibold">
                            <dt>Total</dt><dd><span x-text="money(subtotal() * (1 + (tax || 0) / 100))">{{ number_format($subtotal * (1 + $num($taxPercent) / 100), 2) }}</span> {{ $currency }}</dd>
                        </div>
                    </dl>
                </x-form.section>

                <x-form.section title="Notes" optional>
                    <x-form.field name="notes" label="Notes and terms" full help="Shown on the quotation, and copied to the contract when it is accepted.">
                        <x-form.textarea rows="4" :value="old('notes', $quotation->notes)" />
                    </x-form.field>
                </x-form.section>

                <x-form.footer :cancel="$editing ? route('quotations.show', $quotation) : route('quotations.index')"
                               :submit="$editing ? 'Save quotation' : 'Create quotation'" note="The quotation is logged with your name." />
            </form>
        </div>
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('quotationForm', ({ plans, branches, clientId, tax, next }) => ({
                plans,
                branches,
                clientId,
                tax,
                next,       // the index an added line gets in items[…]
                order: [],  // the lines' indexes, in page order
                totals: {}, // line index => line total
                plansFor(productId) { return this.plans.filter(p => String(p.product_id) === String(productId)); },
                branchesForClient() { return this.branches.filter(b => String(b.client_id) === this.clientId); },
                add() {
                    const index = this.next++;
                    this.$refs.lines.insertAdjacentHTML('beforeend', this.$refs.newLine.innerHTML.replaceAll('__INDEX__', index));
                    document.getElementById(`items.${index}.product_id`).focus();
                },
                subtotal() { return Object.values(this.totals).reduce((sum, total) => sum + total, 0); },
                // || 0: no "-0.00" for an empty price with a discount over 100.
                money(v) { return (v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
                // Sent as items[0], items[1], … in page order, so "Line 2" in a message is the second line here.
                renumber() {
                    this.$refs.lines.querySelectorAll('[data-line]').forEach((line, position) => {
                        line.querySelectorAll('[name^="items["]').forEach(field => {
                            field.name = field.name.replace(/^items\[[^\]]*\]/, `items[${position}]`);
                        });
                    });
                },
            }));

            Alpine.data('quotationLine', (index, line) => ({
                index,
                ...line,
                init() { this.order.push(this.index); },
                number() { return this.order.indexOf(this.index) + 1; },
                usePlanPrice() {
                    const plan = this.plans.find(p => String(p.id) === String(this.subscription_plan_id));
                    if (plan) this.unit_price = Math.round(plan.price * (this.term === 'annual' ? 12 : 1) * 100) / 100;
                },
                // Same rounding as QuotationItem::total(): price per term to the cent, then × terms.
                total() {
                    const perTerm = Math.round((Number(this.unit_price) || 0) * (Number(this.quantity) || 0) * (1 - (Number(this.discount_percent) || 0) / 100) * 100) / 100;
                    return Math.round(perTerm * (Number(this.periods) || 0) * 100) / 100;
                },
                remove() {
                    delete this.totals[this.index];
                    this.order.splice(this.order.indexOf(this.index), 1);
                    this.$root.remove();
                    document.getElementById('items').focus();
                },
            }));
        });
    </script>
</x-app-layout>
