<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreClientRequest;
use App\Models\Client;
use Illuminate\Http\Request;
use App\Http\Requests\UpdateClientRequest;
use App\Models\SubscriptionPlan;
use App\Models\Feature;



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

        return redirect()->route('clients.index')->with('success', 'Client created successfully.');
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
        return redirect()->route('clients.index')->with('success', 'Client updated successfully.');
    }



    public function destroy(Client $client)
    {
        $client->delete();
        return redirect()->route('clients.index')->with('success', 'Client deleted.');
    }
    public function show(Client $client)
    {
        $client->load('subscriptionPlan');
        $plans = SubscriptionPlan::all();
        $features = Feature::all();
        $planFeatures = $client->subscriptionPlan?->features ?? collect();
        return view('clients.show', compact('client', 'plans', 'features', 'planFeatures'));

    }



}
