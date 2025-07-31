<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Client;
use App\Models\Branch;
use App\Models\SubscriptionHistory;

class SubscriptionHistoryController extends Controller
{
    public function index(Client $client)
    {
        $histories = SubscriptionHistory::with('branch')
            ->where('client_id', $client->id)
            ->latest()
            ->get();

        return view('clients.subscription-history', compact('client', 'histories'));
    }

    public function store(Request $request, Client $client)
    {
        $validated = $request->validate([
            'branch_id'   => 'nullable|exists:branches,id',
            'start_date'  => 'nullable|date',
            'end_date'    => 'nullable|date|after_or_equal:start_date',
            'new_price'   => 'nullable|numeric',
            'note'        => 'nullable|string',
        ]);

        $validated['client_id'] = $client->id;

        SubscriptionHistory::create($validated);

        return back()->with('success', 'Subscription history added.');
    }

    public function destroy(Client $client, SubscriptionHistory $subscriptionHistory)
    {
        $subscriptionHistory->delete();

        return back()->with('success', 'Subscription history entry removed.');
    }
}
