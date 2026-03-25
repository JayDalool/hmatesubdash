<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreClientRequest;
use App\Http\Requests\UpdateClientRequest;
use App\Models\Client;
use App\Models\Feature;
use App\Models\Product;
use App\Models\SubscriptionPlan;
use Illuminate\Http\Request;

class ClientController extends Controller
{
    public function index()
    {
        $clients = Client::latest()->get();

        return view('clients.index', compact('clients'));
    }

    public function create()
    {
        $plans = SubscriptionPlan::all();

        return view('clients.create', compact('plans'));
    }

    public function store(StoreClientRequest $request)
    {
        Client::create($request->validated());

        return redirect()
            ->route('clients.index')
            ->with('success', 'Client created successfully.');
    }

    public function edit(Client $client)
    {
        $plans = SubscriptionPlan::all();

        return view('clients.edit', compact('client', 'plans'));
    }

    public function update(UpdateClientRequest $request, Client $client)
    {
        $data = $request->validated();
        $data['suspended_features'] = $request->suspended_features ?? [];

        $client->update($data);
        $client->refresh();

        return redirect()
            ->route('clients.index')
            ->with('success', 'Client updated successfully.');
    }

    public function destroy(Client $client)
    {
        $client->delete();

        return redirect()
            ->route('clients.index')
            ->with('success', 'Client deleted.');
    }

    public function show(Client $client)
    {
        $client->load([
            'subscriptionPlan.features',
            'branches',
            'contacts',
            'payments.branch',
            'notes.user',
            'productSubscriptions.product',
            'productSubscriptions.logs.user',
        ]);

        $plans = SubscriptionPlan::all();
        $features = Feature::all();
        $products = Product::where('is_active', true)->orderBy('name')->get();
        $planFeatures = $client->subscriptionPlan?->features ?? collect();

        return view('clients.show', compact(
            'client',
            'plans',
            'features',
            'products',
            'planFeatures'
        ));
    }
}
