{{-- New contract and Edit contract. A new contract starts with one instalment for the full value
     (ContractController::store); the schedule is split and changed on the contract page. --}}
@php
    // A tampered array value must not break the form; treat it as empty.
    $oldStr = fn (string $key, $default = null) => is_scalar($v = old($key, $default)) ? (string) $v : '';
    $editing = $contract->exists;
    // ContractController::validated keeps the client of a contract with a quotation, payments or
    // subscriptions; say so before a change is refused.
    $quotation = $editing && $contract->quotation_id ? $contract->quotation : null;
    $clientFixed = $editing && ($quotation || $contract->payments()->exists() || $contract->subscriptions()->exists());
    $clientHelp = $clientFixed
        ? 'The contract has ' . ($quotation ? 'a quotation' : 'payments or subscriptions') . ' for this client, so the client cannot change.'
        : null;
    $valueHelp = $editing
        ? 'Changing the value does not change the payment schedule: adjust it on the contract page.'
        : 'The schedule starts as one instalment for this value, due on the start date.';
    $valueInvalid = $errors->has('value');
    $fields = [
        'client_id' => 'Client', 'value' => 'Value', 'issue_date' => 'Issue date', 'start_date' => 'Start date', 'end_date' => 'End date',
        'status' => 'Status', 'status_reason' => 'Reason', 'terms' => 'Terms', 'notes' => 'Internal notes',
    ];
@endphp
<x-app-layout>
    <div class="max-w-[1360px] space-y-4 p-4 text-sm text-gray-900 sm:p-6 lg:p-8">
        <x-flash :with-errors="false" />

        <div>
            <nav aria-label="Breadcrumb" class="mb-1.5 text-[13px] text-gray-600">
                <a href="{{ route('contracts.index') }}" class="hover:underline">Contracts</a> /
                @if($editing)
                    <a href="{{ route('contracts.show', $contract) }}" class="hover:underline">{{ $contract->number }}</a> /
                    <span aria-current="page">Edit</span>
                @else
                    <span aria-current="page">New contract</span>
                @endif
            </nav>
            <h1 class="text-[22px] font-semibold tracking-tight">{{ $editing ? 'Edit contract ' . $contract->number : 'New contract' }}</h1>
            @unless($editing)
                <p class="mt-0.5 text-[13px] text-gray-600">For a contract that did not come from a quotation. It starts with one instalment for the full value.</p>
            @endunless
        </div>

        <div class="max-w-[760px] space-y-4">
            <x-form.errors subject="contract" :fields="$fields" />

            <form method="POST" action="{{ $editing ? route('contracts.update', $contract) : route('contracts.store') }}"
                  class="rounded-[10px] border border-black/[.08] bg-white" x-data="{ status: @js(old('status', $contract->status)) }">
                @csrf
                @if($editing)
                    @method('PUT')
                @endif

                <x-form.section title="Client" description="Who the contract is with.">
                    <x-form.field name="client_id" label="Client" :help="$clientHelp">
                        <x-form.select required>
                            <option value="">Choose…</option>
                            @foreach($clients as $client)
                                <option value="{{ $client->id }}" @selected($oldStr('client_id', $contract->client_id) === (string) $client->id)>{{ $client->name }}</option>
                            @endforeach
                        </x-form.select>
                    </x-form.field>

                    @if($quotation)
                        <div class="min-w-0">
                            <span class="mb-1.5 block text-[13px] font-medium text-gray-900">Quotation</span>
                            <p class="flex h-9 items-center rounded-lg bg-gray-100 px-2.5 text-gray-900">
                                @can('commercial.view')
                                    <a href="{{ route('quotations.show', $quotation) }}" class="text-blue-700 hover:underline">{{ $quotation->number }}</a>
                                @else
                                    {{ $quotation->number }}
                                @endcan
                            </p>
                        </div>
                    @endif
                </x-form.section>

                <x-form.section title="Value and dates">
                    <x-form.field name="value" label="Value" :help="$valueHelp">
                        <div @class([
                            'flex items-stretch overflow-hidden rounded-lg border bg-white',
                            'border-[#dc3c3d] ring-1 ring-[#dc3c3d]' => $valueInvalid,
                            'border-black/[.14] focus-within:border-blue-600 focus-within:ring-1 focus-within:ring-blue-600' => ! $valueInvalid,
                        ])>
                            {{-- One currency: a new contract takes the Settings currency, an existing one keeps its own. --}}
                            <span id="value-currency" class="grid place-items-center bg-gray-100 px-2.5 text-[13px] text-gray-600">{{ $contract->currency }}</span>
                            <input type="number" step="0.01" min="0" max="9999999999.99" id="value" name="value" value="{{ $oldStr('value', $contract->value) }}" placeholder="0.00" required
                                   aria-describedby="value-currency value-help{{ $valueInvalid ? ' value-error' : '' }}" @if($valueInvalid) aria-invalid="true" @endif
                                   class="h-[34px] min-w-0 flex-1 border-0 px-2.5 text-right text-sm tabular-nums text-gray-900 placeholder:text-gray-400 focus:ring-0">
                        </div>
                    </x-form.field>

                    <x-form.field name="issue_date" label="Issue date">
                        <x-form.input type="date" :value="old('issue_date', $contract->issue_date?->format('Y-m-d'))" required />
                    </x-form.field>

                    <x-form.field name="start_date" label="Start date">
                        <x-form.input type="date" :value="old('start_date', $contract->start_date?->format('Y-m-d'))" required />
                    </x-form.field>

                    <x-form.field name="end_date" label="End date" optional>
                        <x-form.input type="date" :value="old('end_date', $contract->end_date?->format('Y-m-d'))" />
                    </x-form.field>
                </x-form.section>

                <x-form.section title="Status">
                    <x-form.field name="status" label="Status" help="Draft and Active contracts count as open in the contract totals.">
                        <x-form.select x-model="status">
                            @foreach(\App\Models\Contract::STATUSES as $value => $text)
                                <option value="{{ $value }}" @selected(old('status', $contract->status) === $value)>{{ $text }}</option>
                            @endforeach
                        </x-form.select>
                    </x-form.field>

                    <x-form.field name="status_reason" label="Reason for cancelling or terminating" full
                                  x-show="status === 'cancelled' || status === 'terminated'">
                        <x-form.input type="text" :value="old('status_reason', $contract->status_reason)" maxlength="1000" />
                    </x-form.field>
                </x-form.section>

                <x-form.section title="Terms and notes" optional>
                    <x-form.field name="terms" label="Terms" full help="Shown on the contract page.">
                        <x-form.textarea rows="5" :value="old('terms', $contract->terms)" />
                    </x-form.field>

                    <x-form.field name="notes" label="Internal notes" full>
                        <x-form.textarea rows="3" :value="old('notes', $contract->notes)" />
                    </x-form.field>
                </x-form.section>

                <x-form.footer :cancel="$editing ? route('contracts.show', $contract) : route('contracts.index')"
                               :submit="$editing ? 'Save contract' : 'Create contract'" note="The contract is logged with your name." />
            </form>
        </div>
    </div>
</x-app-layout>
