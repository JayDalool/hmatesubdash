<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\SubscriptionHistory;
use App\Models\SubscriptionPlan;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\ClientProductSubscriptionLog;
class SubscriptionController extends Controller
{
    protected function resolveEntity(string $type, $id): Model
    {
        return match ($type) {
            'client' => Client::findOrFail($id),
            'branch' => Branch::findOrFail($id),
            default => abort(404),
        };
    }

    public function show(string $type, $id)
    {
        $entity = $this->resolveEntity($type, $id);
        $plans = SubscriptionPlan::with('product')->get();

        return view('subscriptions.show', compact('entity', 'plans'));
    }

    public function update(Request $request, string $type, $id)
    {
        $entity = $this->resolveEntity($type, $id);

        $data = $request->validate([
            'subscription_plan_id'    => 'required|exists:subscription_plans,id',
            'subscription_start_date' => 'required|date',
            'discount_percent'        => 'nullable|numeric|min:0|max:100',
            'term'                    => 'nullable|string|in:monthly,annual',
            'is_suspended'            => 'required|boolean',
        ]);

        $plan = SubscriptionPlan::findOrFail($data['subscription_plan_id']);

        if (!$plan->product_id) {
            return back()->withErrors([
                'subscription' => 'This plan is not linked to a product. Link it to a product first.',
            ]);
        }

        $term = $data['term'] ?? 'monthly';
        $discount = $data['discount_percent'] ?? 0;
        [$listPrice, $finalPrice] = $this->prices($plan, $term, $discount);

        $start = Carbon::parse($data['subscription_start_date']);
        $end = $term === 'annual' ? $start->copy()->addYearNoOverflow() : $start->copy()->addMonthNoOverflow();

        // This form only starts a subscription. An existing one is changed on its license page,
        // where plan changes, suspensions and endings are logged with a reason; saving it here
        // rewrote its end date (start + one term), price and status.
        $existing = ClientProductSubscription::primaryOf(
            $this->subscriptionsOf($entity)->where('product_id', $plan->product_id)->get()
        );
        if ($existing) {
            return back()->withErrors([
                'subscription' => ($entity instanceof Branch ? 'This branch' : 'This client') . ' already has a '
                    . ($plan->product?->name ?? 'subscription for this product') . ' subscription. Change it on its license page.',
            ]);
        }

        $subscription = new ClientProductSubscription([
            'client_id' => $this->clientIdOf($entity),
            'branch_id' => $entity instanceof Branch ? $entity->id : null,
            'product_id' => $plan->product_id,
        ]);
        $oldPrice = 0;

        $subscription->fill([
            'subscription_plan_id' => $plan->id,
            'start_date' => $start,
            'end_date' => $end,
            'term' => $term,
            'list_price' => $listPrice,
            'discount_percent' => $discount,
            'price' => $finalPrice,
            'status' => $data['is_suspended'] ? 'suspended' : $this->dateStatus($end),
        ])->save();

        $this->recordHistory($entity, $subscription, $plan->name, $oldPrice, 'Subscription started');

        return redirect($this->historyUrl($entity))->with('success', 'Subscription started.');
    }

    public function renew(string $type, $id)
    {
        $entity = $this->resolveEntity($type, $id);
        $subscription = $this->primarySubscriptionOf($entity);
        $plan = $subscription?->plan;

        if (!$plan) {
            return back()->withErrors([
                'subscription' => 'Cannot renew because no subscription plan is assigned.',
            ]);
        }

        $term = $subscription->term ?? 'monthly';
        $discount = $subscription->discount_percent ?? 0;
        [$listPrice, $finalPrice] = $this->prices($plan, $term, $discount);

        $today = Carbon::today();
        $start = $subscription->end_date && $subscription->end_date->gte($today)
            ? $subscription->end_date->copy()
            : $today->copy();
        $end = $term === 'annual' ? $start->copy()->addYearNoOverflow() : $start->copy()->addMonthNoOverflow();

        $oldPrice = $subscription->price ?? 0;

        $subscription->update([
            'start_date' => $start,
            'end_date' => $end,
            'list_price' => $listPrice,
            'price' => $finalPrice,
            'status' => $this->dateStatus($end),
        ]);

        $this->recordHistory($entity, $subscription, $plan->name, $oldPrice, 'Subscription renewed');

        return redirect($this->historyUrl($entity))->with('success', 'Subscription renewed successfully.');
    }

    public function suspendFeatures(Request $request, Client $client)
    {
        $data = $request->validate([
            'suspended_features' => ['nullable', 'array'],
        ]);

        $subscription = $client->primarySubscription();

        if (!$subscription) {
            return back()->withErrors([
                'subscription' => 'This client has no subscription to suspend.',
            ]);
        }

        $subscription->update([
            'suspended_features' => $data['suspended_features'] ?? [],
            'status' => 'suspended',
        ]);

        $this->recordHistory(
            $client,
            $subscription,
            $subscription->plan?->name ?? 'N/A',
            $subscription->price ?? 0,
            'Client suspended'
        );

        return redirect(route('clients.show', $client) . '?tab=subscription-history')
            ->with('success', 'Client features suspended successfully.');
    }

    // [price for the term before discount, price after discount]
    private function prices(SubscriptionPlan $plan, string $term, float|string $discount): array
    {
        $listPrice = $term === 'annual' ? $plan->price * 12 : $plan->price;

        return [$listPrice, $listPrice - ($listPrice * $discount / 100)];
    }

    // Same rules as ClientProductSubscription::getCalculatedStatusAttribute(), for the stored column.
    private function dateStatus(Carbon $end): string
    {
        $today = Carbon::today();

        if ($end->lt($today)) {
            return 'expired';
        }

        return $today->diffInDays($end, false) <= 90 ? 'expiring' : 'active';
    }

    private function subscriptionsOf(Model $entity)
    {
        return $entity instanceof Branch
            ? $entity->subscriptions()
            : $entity->clientSubscriptions();
    }

    private function primarySubscriptionOf(Model $entity): ?ClientProductSubscription
    {
        return ClientProductSubscription::primaryOf($this->subscriptionsOf($entity)->get());
    }

    private function clientIdOf(Model $entity): int
    {
        return $entity instanceof Branch ? $entity->client_id : $entity->id;
    }

    private function recordHistory(
        Model $entity,
        ClientProductSubscription $subscription,
        string $planName,
        float|string $oldPrice,
        string $note
    ): void {
        SubscriptionHistory::create([
            'client_id' => $this->clientIdOf($entity),
            'branch_id' => $entity instanceof Branch ? $entity->id : null,
            'client_product_subscription_id' => $subscription->id,
            'plan_name' => $planName,
            'old_price' => $oldPrice,
            'new_price' => $subscription->price ?? 0,
            'discount_percent' => $subscription->discount_percent ?? 0,
            'start_date' => $subscription->start_date,
            'end_date' => $subscription->end_date,
            'note' => $note,
            'changed_by_user_id' => Auth::id(),
            'changed_at' => now(),
        ]);
    }

    private function historyUrl(Model $entity): string
    {
        return $entity instanceof Branch
            ? route('branches.show', [$entity->client_id, $entity->id]) . '?tab=subscription-history'
            : route('clients.show', $entity->id) . '?tab=subscription-history';
    }

    private function logLicenseEvent(
        ?ClientProductSubscription $license,
        string $action,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $note = null
    ): void {
        ClientProductSubscriptionLog::create([
            'client_product_subscription_id' => $license?->id,
            'client_id' => $license?->client_id,
            'product_id' => $license?->product_id,
            'changed_by_user_id' => Auth::id(),
            'action' => $action,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'note' => $note,
        ]);
    }
}
