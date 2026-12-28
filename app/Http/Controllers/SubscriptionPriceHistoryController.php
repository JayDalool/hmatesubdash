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
                'nullable',
                Rule::exists('branches', 'id')->where(fn ($query) => $query->where('client_id', $client->id)),
            ],
            'new_price' => 'required|numeric|min:0',
            'reason'    => 'nullable|string',
        ]);

        $branch = null;

        if (!empty($data['branch_id'])) {
            $branch = $client->branches()->findOrFail($data['branch_id']);
        }

        SubscriptionPriceHistory::create([
            'client_id' => $client->getKey(),
            'branch_id' => $branch?->id,
            'old_price'           => $branch?->price_per_month ?? $client->price_per_month,
            'new_price'           => $data['new_price'],
            'reason'              => $data['reason'],
            'changed_by_user_id'  => Auth::id(),
            'changed_at'          => now(),
        ]);

        // Update price on client or branch model
        if ($branch) {
            $branch->update(['price_per_month' => $data['new_price']]);
        } else {
            $client->update(['price_per_month' => $data['new_price']]);
        }

        return back()->with('success', 'Subscription price updated.');
    }

    // The route is /clients/{client}/subscription-history/{subscriptionHistory}. Laravel passes
    // route parameters in order, so $client must be declared or it lands in $subscriptionHistory.
    public function destroy(Client $client, SubscriptionPriceHistory $subscriptionHistory)
    {
        abort_unless($subscriptionHistory->client()->is($client), 404);

        // Deleting removes part of the price record, so keep what was deleted.
        activity('subscription-history')
            ->causedBy(Auth::user())
            ->performedOn($client)
            ->withProperties(['deleted' => $subscriptionHistory->only([
                'id', 'branch_id', 'old_price', 'new_price', 'reason', 'changed_by_user_id', 'changed_at',
            ])])
            ->log('deleted price history entry');

        $subscriptionHistory->delete();

        return back()->with('success', 'Price history entry deleted.');
    }
}
