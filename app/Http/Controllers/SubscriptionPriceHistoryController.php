<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\SubscriptionPriceHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class SubscriptionPriceHistoryController extends Controller
{



    public function index(Request $request, Client $client)
    {
        $branchId = $request->input('branch_id');

        $history = SubscriptionPriceHistory::where('client_id', $client->getKey())
            ->when($branchId, fn($q)=> $q->where('branch_id', $branchId))
            ->with('branch')
            ->latest('changed_at')->get();

        return view('subscription_history.index', [
            'client' => $client,
            'history' => $history,
            'branchId' => $branchId
        ]);
    }


    public function store(Request $request, Client $client)
    {
        $data = $request->validate([
            'branch_id' => [
                'nullable', 'integer',
                Rule::exists('branches', 'id')->where(fn ($query) => $query->where('client_id', $client->id)),
            ],
            'new_price' => 'required|numeric|min:0|max:99999999.99', // the license price, decimal(10,2)
            'reason'    => 'nullable|string',
        ]);

        $branch = null;

        if (!empty($data['branch_id'])) {
            $branch = $client->branches()->findOrFail($data['branch_id']);
        }

        // The price changed is the agreed price on the subscription the client or branch screen shows.
        $subscription = $branch
            ? $branch->primarySubscription()
            : $client->primarySubscription();

        if (!$subscription) {
            return back()->withInput()->withErrors([
                'new_price' => 'There is no subscription to change the price of. Set one on the Subscription tab first.',
            ]);
        }

        SubscriptionPriceHistory::create([
            'client_id' => $client->getKey(),
            'branch_id' => $branch?->id,
            'client_product_subscription_id' => $subscription->id,
            'old_price'           => $subscription->price ?? 0,
            'new_price'           => $data['new_price'],
            'reason'              => $data['reason'] ?? null,
            'changed_by_user_id'  => Auth::id(),
            'changed_at'          => now(),
        ]);

        $subscription->update(['price' => $data['new_price']]);

        return back()->with('success', 'Subscription price updated.');
    }

    // The route is /clients/{client}/subscription-history/{subscriptionHistory}. Laravel passes
    // route parameters in order, so $client must be declared or it lands in $subscriptionHistory.
    public function destroy(Client $client, SubscriptionPriceHistory $subscriptionHistory)
    {
        abort_unless($subscriptionHistory->client()->is($client), 404);

        // Deleting removes part of the price record, so keep what was deleted. changed_at is logged as
        // stored ("Y-m-d H:i:s"), as before it was cast to a date, so older and newer entries read alike.
        $deleted = $subscriptionHistory->only(['id', 'branch_id', 'old_price', 'new_price', 'reason', 'changed_by_user_id'])
            + ['changed_at' => $subscriptionHistory->getRawOriginal('changed_at')];
        activity('subscription-history')
            ->causedBy(Auth::user())
            ->performedOn($client)
            ->withProperties(['deleted' => $deleted])
            ->log('deleted price history entry');

        $subscriptionHistory->delete();

        return back()->with('success', 'Price history entry deleted.');
    }
}
