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
        $plans = SubscriptionPlan::all();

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
        $basePrice = $plan->price;
        $term = $data['term'] ?? 'monthly';

        $rawPrice = $term === 'annual' ? $basePrice * 12 : $basePrice;
        $discount = $data['discount_percent'] ?? 0;
        $finalPrice = $rawPrice - ($rawPrice * $discount / 100);

        $start = Carbon::parse($data['subscription_start_date']);
        $end = $term === 'annual' ? $start->copy()->addYear() : $start->copy()->addMonth();

        $oldPrice = $entity->price_per_month ?? 0;

        SubscriptionHistory::create([
            'client_id' => $entity instanceof Branch ? $entity->client_id : $entity->id,
            'branch_id' => $entity instanceof Branch ? $entity->id : null,
            'plan_name' => $plan->name,
            'old_price' => $oldPrice,
            'new_price' => $finalPrice,
            'discount_percent' => $discount,
            'start_date' => $start,
            'end_date' => $end,
            'note' => 'Subscription updated',
            'changed_by_user_id' => Auth::id(),
            'changed_at' => now(),
        ]);

        $entity->update([
            'subscription_plan_id'    => $data['subscription_plan_id'],
            'subscription_start_date' => $start,
            'subscription_end_date'   => $end,
            'discount_percent'        => $discount,
            'price_per_month'         => $finalPrice,
            'term'                    => $term,
            'is_suspended'            => $data['is_suspended'],
        ]);

        $redirectUrl = $entity instanceof Branch
            ? route('branches.show', [$entity->client_id, $entity->id]) . '?tab=subscription-history'
            : route('clients.show', $entity->id) . '?tab=subscription-history';

        return redirect($redirectUrl)->with('success', 'Subscription updated.');
    }

    public function renew(string $type, $id)
    {
        $entity = $this->resolveEntity($type, $id);

        if (!$entity->subscription_plan_id) {
            return back()->withErrors([
                'subscription' => 'Cannot renew because no subscription plan is assigned.',
            ]);
        }

        $plan = SubscriptionPlan::findOrFail($entity->subscription_plan_id);
        $term = $entity->term ?? 'monthly';
        $discount = $entity->discount_percent ?? 0;

        $basePrice = $plan->price;
        $rawPrice = $term === 'annual' ? $basePrice * 12 : $basePrice;
        $finalPrice = $rawPrice - ($rawPrice * $discount / 100);

        $currentEnd = $entity->subscription_end_date
            ? Carbon::parse($entity->subscription_end_date)
            : null;

        $today = Carbon::today();

        $start = $currentEnd && $currentEnd->gte($today)
            ? $currentEnd->copy()
            : $today->copy();

        $end = $term === 'annual'
            ? $start->copy()->addYear()
            : $start->copy()->addMonth();

        SubscriptionHistory::create([
            'client_id' => $entity instanceof Branch ? $entity->client_id : $entity->id,
            'branch_id' => $entity instanceof Branch ? $entity->id : null,
            'plan_name' => $plan->name,
            'old_price' => $entity->price_per_month ?? 0,
            'new_price' => $finalPrice,
            'discount_percent' => $discount,
            'start_date' => $start,
            'end_date' => $end,
            'note' => 'Subscription renewed',
            'changed_by_user_id' => Auth::id(),
            'changed_at' => now(),
        ]);

        $entity->update([
            'subscription_start_date' => $start,
            'subscription_end_date'   => $end,
            'price_per_month'         => $finalPrice,
            'is_suspended'            => false,
        ]);

        $redirectUrl = $entity instanceof Branch
            ? route('branches.show', [$entity->client_id, $entity->id]) . '?tab=subscription-history'
            : route('clients.show', $entity->id) . '?tab=subscription-history';

        return redirect($redirectUrl)->with('success', 'Subscription renewed successfully.');
    }

    public function suspendFeatures(Request $request, Client $client)
    {
        $data = $request->validate([
            'suspended_features' => ['nullable', 'array'],
        ]);

        $client->update([
            'suspended_features' => $data['suspended_features'] ?? [],
            'is_suspended' => true,
        ]);

        SubscriptionHistory::create([
            'client_id' => $client->id,
            'branch_id' => null,
            'plan_name' => $client->subscriptionPlan?->name ?? 'N/A',
            'old_price' => $client->price_per_month ?? 0,
            'new_price' => $client->price_per_month ?? 0,
            'discount_percent' => $client->discount_percent ?? 0,
            'start_date' => $client->subscription_start_date,
            'end_date' => $client->subscription_end_date,
            'note' => 'Client suspended',
            'changed_by_user_id' => Auth::id(),
            'changed_at' => now(),
        ]);

        return redirect(route('clients.show', $client) . '?tab=subscription-history')
            ->with('success', 'Client features suspended successfully.');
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
