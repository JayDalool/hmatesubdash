@php
    $lifecyclePlans = \App\Models\SubscriptionPlan::where('product_id', $license->product_id)->orderBy('name')->get();
    $lifecycleLogs = $license->logs()->with('user')->limit(25)->get();
    $currentStatus = $license->calculated_status;
    $renewsTo = $license->end_date && in_array($license->term, ['monthly', 'annual'], true)
        ? \App\Http\Controllers\SubscriptionLifecycleController::renewedEnd($license)->toDateString() : null;
    // A tampered request can post a list (reason[]=x); old() gives it back, which is no text to show.
    $oldStr = fn (string $key, $default = null) => is_scalar($v = old($key, $default)) ? (string) $v : '';
@endphp

<section class="form-card w-full" x-data="{ action: @js(old('action', 'change_plan')) }">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-5">
        <div>
            <h2 class="text-lg font-semibold text-slate-900">Change subscription</h2>
            <p class="text-sm text-slate-500">Upgrade, downgrade, renew, suspend, reactivate, cancel or terminate. Each change is recorded with its reason and effective date.</p>
        </div>
        <span class="inline-flex px-3 py-1 rounded-full text-xs font-semibold {{ \App\Models\ClientProductSubscription::statusBadge($currentStatus) }}">
            {{ \App\Models\ClientProductSubscription::statusLabel($currentStatus) }}
        </span>
    </div>

    <form method="POST" action="{{ route('licenses.lifecycle', $license) }}" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
        @csrf
        <div class="md:col-span-3">
            <label class="form-label" for="lifecycle-action">Action</label>
            <select id="lifecycle-action" name="action" class="input" x-model="action">
                @foreach(\App\Http\Controllers\SubscriptionLifecycleController::ACTIONS as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-3">
            <label class="form-label" for="lifecycle-date">Effective date</label>
            <input id="lifecycle-date" type="date" name="effective_date" value="{{ $oldStr('effective_date', today()->toDateString()) }}" class="input" required
                aria-describedby="lifecycle-date-help"
                :max="['change_plan', 'renew', 'suspend', 'reactivate'].includes(action) ? '{{ today()->toDateString() }}' : null">
            {{-- Shown before Alpine starts as well, for the action the form opens with. --}}
            @php($openAction = old('action', 'change_plan'))
            <p id="lifecycle-date-help" class="mt-1 text-xs text-slate-500">
                <span x-show="['change_plan', 'suspend', 'reactivate'].includes(action)" @style(['display: none' => ! in_array($openAction, ['change_plan', 'suspend', 'reactivate'], true)])>Takes effect when saved: today or earlier.</span>
                <span x-show="action === 'terminate'" @style(['display: none' => $openAction !== 'terminate'])>A later date: it ends then, or on its end date if that is sooner, and is not renewed. Until then it shows as Cancelled, or stays Suspended.</span>
                <span x-show="action === 'cancel'" @style(['display: none' => $openAction !== 'cancel'])>Runs to its end date and is not renewed.</span>
                <span x-show="action === 'renew'" @style(['display: none' => $openAction !== 'renew'])>@if($license->status === 'terminated')Terminated: reactivate it first if it continues.@elseif($renewsTo)Today or earlier. Adds one {{ $license->term === 'annual' ? 'year' : 'month' }} at the agreed price: it then ends on {{ $renewsTo }}.@else This license has no end date or term to renew from: change its end date instead.@endif</span>
            </p>
        </div>
        <div class="md:col-span-3" x-show="action === 'change_plan'">
            <label class="form-label" for="lifecycle-plan">New plan</label>
            <select id="lifecycle-plan" name="new_plan_id" class="input">
                <option value="">Choose…</option>
                @foreach($lifecyclePlans as $plan)
                    <option value="{{ $plan->id }}" @selected(old('new_plan_id') == $plan->id) @disabled($plan->id === $license->subscription_plan_id)>
                        {{ $plan->name }} ({{ number_format((float) $plan->price, 2) }}/mo){{ $plan->id === $license->subscription_plan_id ? ' · current' : '' }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-3" x-show="action === 'change_plan'">
            <label class="form-label" for="lifecycle-price">Agreed price per {{ $license->term === 'annual' ? 'year' : 'month' }} <span class="text-slate-400 font-normal">(optional)</span></label>
            <input id="lifecycle-price" type="number" step="0.01" min="0" max="99999999.99" name="new_price" value="{{ $oldStr('new_price') }}" class="input" placeholder="Plan price less {{ (float) $license->discount_percent }}%">
        </div>
        <div class="md:col-span-12">
            <label class="form-label" for="lifecycle-reason">Reason <span class="text-slate-400 font-normal" x-show="['change_plan', 'reactivate', 'renew'].includes(action)">(optional)</span></label>
            <input id="lifecycle-reason" type="text" name="reason" value="{{ $oldStr('reason') }}" class="input" maxlength="1000">
        </div>
        <div class="md:col-span-12 flex justify-end">
            <button type="submit" class="btn-primary"
                x-on:click="if (action === 'terminate' && ! confirm('Terminate this subscription? It ends on the effective date, or on its current end date if that is sooner, and is not renewed.')) $event.preventDefault()">
                Save change
            </button>
        </div>
    </form>

    <div class="mt-8">
        <h3 class="text-base font-semibold text-slate-900 mb-3">History</h3>
        @if($lifecycleLogs->isEmpty())
            <p class="text-sm text-slate-500">No changes recorded yet.</p>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-slate-600">
                        <tr>
                            <th class="px-4 py-2 text-left font-semibold">When</th>
                            <th class="px-4 py-2 text-left font-semibold">Action</th>
                            <th class="px-4 py-2 text-left font-semibold">Effective</th>
                            <th class="px-4 py-2 text-left font-semibold">Reason / note</th>
                            <th class="px-4 py-2 text-left font-semibold">By</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($lifecycleLogs as $log)
                            <tr class="border-t border-slate-100 align-top">
                                <td class="px-4 py-2 text-slate-600 whitespace-nowrap">{{ $log->created_at?->format('Y-m-d H:i') }}</td>
                                <td class="px-4 py-2 font-medium text-slate-900">{{ ucfirst(str_replace('_', ' ', $log->action)) }}</td>
                                <td class="px-4 py-2 text-slate-600 whitespace-nowrap">{{ $log->effective_date?->format('Y-m-d') ?? '—' }}</td>
                                <td class="px-4 py-2 text-slate-600">{{ $log->note ?? '—' }}</td>
                                <td class="px-4 py-2 text-slate-600">{{ $log->user?->name ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</section>
