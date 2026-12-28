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
    public function index(Request $request)
    {
        $search = trim($request->input('q', ''));
        $now = now();

        $query = Client::latest();

        if ($search !== '') {
            $query->where(function ($q) use ($search, $request) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('location', 'like', "%{$search}%");

                // Searching by host would reveal database details to users who cannot see them.
                if ($request->user()->can('credentials.view')) {
                    $q->orWhere('db_host', 'like', "%{$search}%");
                }
            });
        }

        $clients = $query->get();

        $activeCount = $clients->filter(function ($c) use ($now) {
            if ($c->is_suspended) return false;
            $end = $c->subscription_end_date ? \Carbon\Carbon::parse($c->subscription_end_date) : null;
            return $end && $now->lte($end) && $now->diffInMonths($end) > 3;
        })->count();

        $expiringCount = $clients->filter(function ($c) use ($now) {
            if ($c->is_suspended) return false;
            $end = $c->subscription_end_date ? \Carbon\Carbon::parse($c->subscription_end_date) : null;
            return $end && $now->lte($end) && $now->diffInMonths($end) <= 3;
        })->count();

        $expiredCount = $clients->filter(function ($c) use ($now) {
            if ($c->is_suspended) return false;
            $end = $c->subscription_end_date ? \Carbon\Carbon::parse($c->subscription_end_date) : null;
            return !$end || $now->gt($end);
        })->count();

        $suspendedCount = $clients->filter(fn($c) => (bool) $c->is_suspended)->count();

        return view('clients.index', compact(
            'clients', 'search', 'activeCount', 'expiringCount', 'expiredCount', 'suspendedCount'
        ));
    }

    public function create()
    {
        $plans = SubscriptionPlan::all();

        return view('clients.create', compact('plans'));
    }

    public function store(StoreClientRequest $request)
    {
        Client::create($this->withoutCredentialsUnlessAllowed($request->validated()));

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
