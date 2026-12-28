<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreClientRequest;
use App\Http\Requests\UpdateClientRequest;
use App\Models\AccessRequest;
use App\Models\Attachment;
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

        $clients = $query->with('clientSubscriptions')->get();

        $statusCounts = $clients->countBy(fn (Client $c) => $c->subscriptionStatus());
        $activeCount = $statusCounts->get('active', 0);
        $expiringCount = $statusCounts->get('expiring', 0);
        $expiredCount = $statusCounts->get('expired', 0);
        $suspendedCount = $statusCounts->get('suspended', 0);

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
        // Live-access requests are the audit trail of who worked on the client's servers; the
        // foreign key keeps them, so the client stays too.
        if (AccessRequest::where('client_id', $client->id)->exists()) {
            return back()->with('error', 'This client has live-access requests on record, which are kept for the audit trail, so it cannot be deleted.');
        }

        // The database would delete these with the client (cascade), and with them the money
        // history. They have their own delete rules; the client goes only once they are gone.
        $records = array_filter([
            'quotation' => $client->quotations()->count(),
            'contract' => $client->contracts()->count(),
            'payment' => $client->payments()->count(),
            'ticket' => \App\Models\Ticket::where('client_id', $client->id)->count(),
        ]);
        if ($records) {
            $list = collect($records)->map(fn ($count, $name) => $count . ' ' . \Illuminate\Support\Str::plural($name, $count))->join(', ', ' and ');

            return back()->with('error', "{$client->name} has {$list}. They would be deleted with the client, so it cannot be deleted while they exist.");
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($client) {
            Attachment::deleteFor($client->getMorphClass(), [$client->id]);
            $client->delete();
        });

        return redirect()
            ->route('clients.index')
            ->with('success', 'Client deleted.');
    }

    public function show(Client $client)
    {
        $client->load([
            'clientSubscriptions.plan.features',
            'branches.subscriptions',
            'contacts',
            'payments.branch',
            'payments.contract',
            'payments.attachments',
            'quotations.items',
            'contracts.instalments',
            'contracts.payments',
            'attachments.uploadedBy',
            'notes.user',
            'productSubscriptions.product',
            'productSubscriptions.branch',
            'productSubscriptions.plan',
            'productSubscriptions.logs.user',
        ]);

        $plans = SubscriptionPlan::with('product')->get();
        $features = Feature::all();
        $products = Product::where('is_active', true)->orderBy('name')->get();
        $planFeatures = $client->primarySubscription()?->plan?->features ?? collect();

        return view('clients.show', compact(
            'client',
            'plans',
            'features',
            'products',
            'planFeatures'
        ));
    }
}
