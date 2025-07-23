<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\SubscriptionPriceHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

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
            'branch_id' => 'nullable|exists:branches,id',
            'new_price' => 'required|numeric',
            'reason'    => 'nullable|string',
            ]);

        SubscriptionPriceHistory::create([
            'client_id' => $client->getKey(),
            'branch_id' => $data['branch_id'] ?? null,
            'old_price'           => $client->price_per_month,
            'new_price'           => $data['new_price'],
            'reason'              => $data['reason'],
            'changed_by_user_id'  => Auth::id(),
            'changed_at'          => now(),
        ]);

        // Update price on client or branch model
        if (!empty($data['branch_id'])) {
            $branch = $client->branches()->find($data['branch_id']);
            if ($branch) {
                $branch->update(['price_per_month' => $data['new_price']]);
            }
        } else {
            $client->update(['price_per_month' => $data['new_price']]);
        }

        return back()->with('success', 'Subscription price updated.');
    }

    public function destroy(SubscriptionPriceHistory $subscriptionHistory)
    {
        $subscriptionHistory->delete();

        return back()->with('success', 'Price history entry deleted.');
    }
}
