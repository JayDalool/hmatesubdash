<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Branch;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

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
            'client_id' => $entity->client_id ?? $entity->id,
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

        return back()->with('success', 'Subscription updated.')->with('tab', 'subscription-history');
    }
}
