{{-- Add lead and Edit lead. The stage, follow-ups and converting to a client are on the lead page. --}}
@php
    // A tampered array value must not break the form; treat it as empty.
    $oldStr = fn (string $key, $default = null) => is_scalar($v = old($key, $default)) ? (string) $v : '';
    $editing = $lead->exists;
    // The expected value is in the currency of the day the lead was added (Lead::booted).
    $currency = $lead->currency ?? \App\Support\Settings::currency();
    $valueInvalid = $errors->has('expected_value');
    $source = $oldStr('source', $lead->source);
    // config('leads.sources') is what the form offers; an older lead's own source stays selectable so a save keeps it.
    $sources = collect(config('leads.sources'))->when($source !== '' && ! in_array($source, config('leads.sources'), true), fn ($s) => $s->push($source));
    $fields = [
        'company_name' => 'Company / clinic', 'contact_name' => 'Contact person', 'email' => 'Email', 'phone' => 'Phone', 'location' => 'Location',
        'product_id' => 'Interested in', 'subscription_plan_id' => 'Plan', 'branches_count' => 'Branches', 'expected_value' => 'Expected value',
        'owner_user_id' => 'Owner', 'source' => 'Source', 'next_follow_up_on' => 'Next follow-up', 'notes' => 'Notes',
    ];
@endphp
<x-app-layout>
    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        <x-flash :with-errors="false" />

        <div>
            <nav aria-label="Breadcrumb" class="mb-1.5 text-[13px] text-gray-600">
                <a href="{{ route('leads.index') }}" class="hover:underline">Leads</a> /
                @if($editing)
                    <a href="{{ route('leads.show', $lead) }}" class="hover:underline">{{ $lead->company_name }}</a> /
                    <span aria-current="page">Edit</span>
                @else
                    <span aria-current="page">Add lead</span>
                @endif
            </nav>
            <h1 class="text-[22px] font-semibold tracking-tight">{{ $editing ? 'Edit ' . $lead->company_name : 'Add lead' }}</h1>
            <p class="mt-0.5 text-[13px] text-gray-600">
                {{ $editing ? 'Change the stage, record follow-ups and convert the lead on the lead page.' : 'It starts at stage New. Follow-ups, stage changes and converting it to a client happen on the lead page.' }}
            </p>
        </div>

        <div class="max-w-[760px] space-y-4">
            <x-form.errors subject="lead" :fields="$fields" />

            <form method="POST" action="{{ $editing ? route('leads.update', $lead) : route('leads.store') }}"
                  class="rounded-[10px] border border-black/[.08] bg-white"
                  x-data="{ productId: @js($oldStr('product_id', $lead->product_id)), plans: @js($plans) }">
                @csrf
                @if($editing)
                    @method('PUT')
                @endif

                <x-form.section title="Company and contact" description="Who the lead is. Converting it makes a client and a contact from these.">
                    <x-form.field name="company_name" label="Company / clinic">
                        <x-form.input type="text" :value="old('company_name', $lead->company_name)" maxlength="255" required />
                    </x-form.field>

                    <x-form.field name="contact_name" label="Contact person" optional>
                        <x-form.input type="text" :value="old('contact_name', $lead->contact_name)" maxlength="255" />
                    </x-form.field>

                    <x-form.field name="email" label="Email" optional>
                        <x-form.input type="email" :value="old('email', $lead->email)" maxlength="255" />
                    </x-form.field>

                    <x-form.field name="phone" label="Phone" optional>
                        <x-form.input type="text" :value="old('phone', $lead->phone)" maxlength="50" />
                    </x-form.field>

                    <x-form.field name="location" label="Location" optional>
                        <x-form.input type="text" :value="old('location', $lead->location)" maxlength="255" />
                    </x-form.field>
                </x-form.section>

                <x-form.section title="Interest" optional description="A converted lead starts its quotation with this product, plan and number of branches.">
                    <x-form.field name="product_id" label="Interested in">
                        <x-form.select x-model="productId">
                            <option value="">Not chosen</option>
                            @foreach($products as $product)
                                <option value="{{ $product->id }}" @selected($oldStr('product_id', $lead->product_id) === (string) $product->id)>{{ $product->name }}</option>
                            @endforeach
                        </x-form.select>
                    </x-form.field>

                    <x-form.field name="subscription_plan_id" label="Plan" help="Lists the chosen product's plans.">
                        <x-form.select>
                            <option value="">No plan</option>
                            <template x-for="p in plans.filter(p => String(p.product_id) === productId)" :key="p.id">
                                <option :value="p.id" x-text="p.name" :selected="String(p.id) === @js($oldStr('subscription_plan_id', $lead->subscription_plan_id))"></option>
                            </template>
                        </x-form.select>
                    </x-form.field>

                    <x-form.field name="branches_count" label="Branches">
                        <x-form.input type="number" min="0" :value="old('branches_count', $lead->branches_count)" class="tabular-nums" />
                    </x-form.field>

                    <x-form.field name="expected_value" label="Expected value" help="For reference; the quotation uses the plan prices.">
                        <div @class([
                            'flex items-stretch overflow-hidden rounded-lg border bg-white',
                            'border-[#dc3c3d] ring-1 ring-[#dc3c3d]' => $valueInvalid,
                            'border-black/[.14] focus-within:border-blue-600 focus-within:ring-1 focus-within:ring-blue-600' => ! $valueInvalid,
                        ])>
                            <span id="expected_value-currency" class="grid place-items-center bg-gray-100 px-2.5 text-[13px] text-gray-600">{{ $currency }}</span>
                            <input type="number" min="0" step="0.01" max="9999999999.99" id="expected_value" name="expected_value" value="{{ $oldStr('expected_value', $lead->expected_value) }}" placeholder="0.00"
                                   aria-describedby="expected_value-currency expected_value-help{{ $valueInvalid ? ' expected_value-error' : '' }}" @if($valueInvalid) aria-invalid="true" @endif
                                   class="h-[34px] min-w-0 flex-1 border-0 px-2.5 text-right text-sm tabular-nums text-gray-900 placeholder:text-gray-400 focus:ring-0">
                        </div>
                    </x-form.field>
                </x-form.section>

                <x-form.section title="Follow-up" optional>
                    <x-form.field name="owner_user_id" label="Owner">
                        <x-form.select>
                            <option value="">No owner</option>
                            @foreach($staff as $user)
                                <option value="{{ $user->id }}" @selected($oldStr('owner_user_id', $lead->owner_user_id) === (string) $user->id)>{{ $user->name }}</option>
                            @endforeach
                        </x-form.select>
                    </x-form.field>

                    <x-form.field name="source" label="Source">
                        <x-form.select>
                            <option value="">Not recorded</option>
                            @foreach($sources as $option)
                                <option @selected($source === $option)>{{ $option }}</option>
                            @endforeach
                        </x-form.select>
                    </x-form.field>

                    <x-form.field name="next_follow_up_on" label="Next follow-up" help="From this date the lead shows under Follow-up due.">
                        <x-form.input type="date" :value="old('next_follow_up_on', $lead->next_follow_up_on?->toDateString())" />
                    </x-form.field>

                    <x-form.field name="notes" label="Notes" full>
                        <x-form.textarea rows="3" :value="old('notes', $lead->notes)" />
                    </x-form.field>
                </x-form.section>

                <x-form.footer :cancel="$editing ? route('leads.show', $lead) : route('leads.index')" :submit="$editing ? 'Save changes' : 'Save lead'"
                               :note="$editing ? null : 'The lead is logged with your name.'" />
            </form>
        </div>
    </div>
</x-app-layout>
